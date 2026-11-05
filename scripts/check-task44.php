<?php
/** Local-only native subscription and HTTP v1 transport regression. */
$credentials = tempnam(sys_get_temp_dir(), 'c24-fcm-test-');
$key = openssl_pkey_new(['private_key_bits'=>2048]);
openssl_pkey_export($key, $private);
file_put_contents($credentials, json_encode(['project_id'=>'cafe24-test','client_email'=>'test@example.invalid','private_key'=>$private]));
chmod($credentials,0600);
define('CAFE24_FCM_CREDENTIALS', $credentials);
require '/var/www/html/wp-load.php';
use Cafe24\Ops\FCM;
use Cafe24\Ops\Push;
use Cafe24\Ops\Push_Delivery;
function verify44($ok,$message) { if (!$ok) throw new RuntimeException($message); echo "PASS $message\n"; }
$users=[];$ids=[];
try {
    verify44(!FCM::valid_token('http://localhost') && FCM::valid_token(str_repeat('x',64)), 'token boundary validation');
    for($i=0;$i<2;$i++) { $id=wp_insert_user(['user_login'=>'task44-'.wp_generate_uuid4(),'user_pass'=>wp_generate_password(32),'role'=>'waiter']); if(is_wp_error($id))throw new RuntimeException('fixture');$users[]=$id; }
    wp_set_current_user($users[0]);
    $secret=bin2hex(random_bytes(32));
    $old='test44:'.bin2hex(random_bytes(32));$new='test44:'.bin2hex(random_bytes(32));
    $first=Push::subscribe(['installation_secret'=>$secret,'platform'=>'android','token'=>$old]);verify44(!is_wp_error($first),'native authenticated registration');$ids[]=$first['id'];
    $same=Push::subscribe(['installation_secret'=>$secret,'platform'=>'android','token'=>$old]);verify44($same['id']===$first['id'],'idempotent native registration');
    wp_set_current_user($users[1]);$foreign=Push::subscribe(['installation_secret'=>$secret,'platform'=>'android','token'=>$old]);verify44(is_wp_error($foreign)&&$foreign->get_error_code()==='forbidden','account cannot take another token');
    wp_set_current_user($users[0]);$rotated=Push::subscribe(['installation_secret'=>$secret,'platform'=>'android','token'=>$new,'previous_token'=>$old]);verify44(!is_wp_error($rotated),'rotated token registration');$ids[]=$rotated['id'];
    global $wpdb;
    verify44(!(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}c24_push_subscriptions WHERE id=%d",$first['id'])),'old token removed after replacement');
    $background='test44:'.bin2hex(random_bytes(32));
    wp_set_current_user(0);
    $denied=Push::rotate_native(['previous_token'=>$new,'token'=>$background,'installation_secret'=>str_repeat('0',64)]);
    verify44(is_wp_error($denied),'background rotation rejects wrong installation credential');
    $rotatedBody=['previous_token'=>$new,'token'=>$background,'installation_secret'=>$secret];
    verify44(!is_wp_error(Push::rotate_native($rotatedBody)),'background rotation without WordPress session');
    verify44(!is_wp_error(Push::rotate_native($rotatedBody)),'background rotation retry idempotent');
    verify44((int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}c24_push_subscriptions WHERE endpoint_hash=%s",hash('sha256','fcm:'.$background)))===$rotated['id'],'rotation preserves outbox subscription identity');
    $new=$background;
    $seen=[];$status=200;$gone=false;
    $http=static function($pre,$args,$url) use (&$seen,&$status,&$gone) {
        if($url==='https://oauth2.googleapis.com/token')return ['headers'=>[],'response'=>['code'=>200],'body'=>'{"access_token":"fixture-access","expires_in":3600}'];
        $seen=json_decode($args['body'],true);
        return ['headers'=>[],'response'=>['code'=>$status],'body'=>$gone?' {"error":{"details":[{"errorCode":"UNREGISTERED"}]}}':'{}'];
    };
    add_filter('pre_http_request',$http,10,3);
    $payload=['title'=>'Test','body'=>'Body','tag'=>'event-test','url'=>home_url('/staff/')];
    verify44(Push_Delivery::send(['endpoint'=>'fcm:'.$new],$payload)['ok'],'outbox routes native subscriptions to HTTP v1 transport');
    verify44($seen['message']['android']['priority']==='HIGH' && $seen['message']['android']['notification']['sound']==='default' && $seen['message']['android']['notification']['channel_id']==='cafe24_orders_v2','audible high-priority channel payload');
    $status=503;verify44(FCM::send($new,$payload)['retry'],'transient FCM failure retries');
    $status=404;$gone=true;verify44(FCM::send($new,$payload)['gone'],'UNREGISTERED revokes token');
    remove_filter('pre_http_request',$http,10);
    Push_Delivery::logout($users[0]);
    verify44(!(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}c24_push_subscriptions WHERE user_id=%d",$users[0])),'logout revokes native subscription');
    verify44(is_wp_error(Push::rotate_native($rotatedBody)),'logout prevents background token re-registration');
} finally {
    require_once ABSPATH.'wp-admin/includes/user.php';
    foreach($users as $id){Push_Delivery::logout($id);wp_delete_user($id);}
    unlink($credentials);
}
