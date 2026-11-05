<?php
/** Real independent PHP/MySQL processes. Only creates/removes its own fixtures. */
require '/var/www/html/wp-load.php';
use Cafe24\Ops\Staff_Feed;
use Cafe24\Security\Rate_Limiter;
use Cafe24\Tables\Tables;
use Cafe24\Orders\Orders;
use Cafe24\Catalog\Categories;
use Cafe24\Catalog\Products;
use Cafe24\Security\Guest_Session;
use Cafe24\Security\Origin;

global $wpdb;
$mode = $argv[1] ?? '';
if ($mode === 'rate') {
    $result = Rate_Limiter::hit($argv[2], 20, 3600);
    echo is_wp_error($result) ? 'blocked' : 'allowed'; exit;
}
if (in_array($mode, ['order','settle'], true)) {
    $fixture=json_decode(file_get_contents($argv[2]),true);
    $_SERVER['HTTP_ORIGIN']=Origin::site_origin();
    $_SERVER['REMOTE_ADDR']='192.0.2.212';
    if ($mode==='order') {
        Guest_Session::set_cookie($fixture['session']['secret'],time()+3600);
        $_SERVER['HTTP_X_CAFE24_CSRF']=$fixture['session']['csrf_token'];
        $result=Orders::create_from_guest($fixture['body'],$fixture['key']);
        echo json_encode(is_wp_error($result)?['error'=>$result->get_error_code()]:['id'=>$result['order']['id']]);
    } else {
        wp_set_current_user($fixture['admin']);
        $result=Orders::settle($fixture['order'],'cash',$fixture['version']);
        echo json_encode(is_wp_error($result)?['error'=>$result->get_error_code()]:['id'=>$result['order']['id']]);
    }
    exit;
}
if ($mode === 'feed') {
    [$script, $mode, $dir, $table, $tag] = $argv;
    $wpdb->query('START TRANSACTION');
    $wpdb->insert($wpdb->prefix.'c24_calls', ['table_id'=>(int)$table,'opened_by_session_id'=>0,'status'=>'open','created_at'=>gmdate('Y-m-d H:i:s')]);
    $call = (int)$wpdb->insert_id;
    $wpdb->insert($wpdb->prefix.'c24_events', ['call_id'=>$call,'type'=>'call_opened','created_at'=>gmdate('Y-m-d H:i:s')]);
    $event = (int)$wpdb->insert_id;
    file_put_contents("$dir/$tag.tmp", json_encode(['call'=>$call,'event'=>$event]));
    rename("$dir/$tag.tmp", "$dir/$tag.json");
    if ($tag === 'a') {
        $deadline = microtime(true)+20;
        while (!is_file("$dir/release") && microtime(true)<$deadline) usleep(10000);
        if (!is_file("$dir/release")) { $wpdb->query('ROLLBACK'); exit(2); }
    }
    $wpdb->query('COMMIT'); exit;
}
function check($ok, $message): void { if (!$ok) throw new RuntimeException($message); echo "PASS $message\n"; }
function child(array $args): array {
    $pipes=[];
    $process=proc_open(array_merge([PHP_BINARY,__FILE__],$args),[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start worker');
    return [$process,$pipes];
}
function finish(array $worker): string {
    [$process,$pipes]=$worker;
    $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);
    if (proc_close($process)!==0) throw new RuntimeException('Worker failed: '.$error);
    return trim($out);
}
function waitFile(string $path): array {
    $deadline=microtime(true)+15;
    while (!is_file($path) && microtime(true)<$deadline) usleep(10000);
    if (!is_file($path)) throw new RuntimeException('Barrier timeout');
    return json_decode(file_get_contents($path),true);
}
$admin=(int)(get_users(['role'=>'administrator','fields'=>'ID','number'=>1])[0]??0);
if (!$admin) throw new RuntimeException('Administrator fixture missing');
wp_set_current_user($admin);
$dir=sys_get_temp_dir().'/c24-race-'.bin2hex(random_bytes(8));mkdir($dir,0700);
$table=Tables::create(['label'=>'Concurrency fixture','active'=>true]);
if (is_wp_error($table)) throw new RuntimeException($table->get_error_code());
$tid=(int)$table['id'];$a=null;$b=null;
$bucket='race-'.bin2hex(random_bytes(16));
$oid=0;$pid=0;$cid=0;
try {
    $wa=child(['feed',$dir,(string)$tid,'a']);$a=waitFile("$dir/a.json");
    $wb=child(['feed',$dir,(string)$tid,'b']);$b=waitFile("$dir/b.json");finish($wb);
    check($a['event']<$b['event'],'lower event reserved before higher event commits');
    $first=Staff_Feed::feed(0);$calls=array_column($first['snapshot']['calls'],'id');
    check(in_array($b['call'],$calls) && !in_array($a['call'],$calls),'first snapshot sees only committed call');
    file_put_contents("$dir/release",'1');finish($wa);
    $next=Staff_Feed::feed($first['cursor']);$calls=array_column($next['snapshot']['calls'],'id');
    check(in_array($a['call'],$calls) && in_array($b['call'],$calls),'next poll sees late lower-ID commit with previous cursor');
    $workers=[];
    for($i=0;$i<32;$i++) $workers[]=child(['rate',$bucket]);
    $allowed=0;$blocked=0;
    foreach($workers as $worker) { $result=finish($worker);$allowed+=($result==='allowed');$blocked+=($result==='blocked'); }
    check($allowed===20 && $blocked===12,'32 concurrent requests: exactly 20 accepted, 12 limited');
    $category=Categories::create(['name_fa'=>'Concurrency-only category','active'=>true]);
    if(is_wp_error($category))throw new RuntimeException($category->get_error_code());
    $cid=(int)$category['id'];
    $product=Products::create(['name_fa'=>'Concurrency-only product','price_toman'=>24000,'categories'=>[$cid],'primary_category_id'=>$cid,'available'=>true,'status'=>'publish']);
    if(is_wp_error($product))throw new RuntimeException($product->get_error_code());
    $pid=(int)$product['id'];
    $session=Guest_Session::create_for_table($tid);
    if(is_wp_error($session))throw new RuntimeException($session->get_error_code());
    $fixture=['admin'=>$admin,'session'=>$session,'key'=>'race-'.wp_generate_uuid4(),'body'=>['items'=>[['product_id'=>$pid,'quantity'=>2,'expected_unit_price_toman'=>24000]]]];
    $fixture_path="$dir/private.json";file_put_contents($fixture_path,json_encode($fixture));chmod($fixture_path,0600);
    $workers=[];for($i=0;$i<8;$i++)$workers[]=child(['order',$fixture_path]);
    $success=[];foreach($workers as $worker){$r=json_decode(finish($worker),true);if(isset($r['id']))$success[]=$r['id'];}
    $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}c24_orders WHERE session_id=%d",$session['session_id']));
    $oid=(int)($ids[0]??0);
    check(count($ids)===1 && count($success)>0 && count(array_unique($success))===1,'8 simultaneous identical submissions create exactly one order');
    Guest_Session::set_cookie($session['secret'],time()+3600);$_SERVER['HTTP_X_CAFE24_CSRF']=$session['csrf_token'];$_SERVER['HTTP_ORIGIN']=Origin::site_origin();
    $replay=Orders::create_from_guest($fixture['body'],$fixture['key']);
    check(!is_wp_error($replay) && !$replay['created'] && (int)$replay['order']['id']===$oid,'retry after submission race recovers the same order');
    $version=(int)$replay['order']['version'];
    foreach(['accepted','preparing','served'] as $status){$changed=Orders::update_status($oid,$status,$version);if(is_wp_error($changed))throw new RuntimeException($changed->get_error_code());$version=(int)$changed['version'];}
    $fixture['order']=$oid;$fixture['version']=$version;file_put_contents($fixture_path,json_encode($fixture));
    $workers=[];for($i=0;$i<8;$i++)$workers[]=child(['settle',$fixture_path]);
    foreach($workers as $worker){$r=json_decode(finish($worker),true);check(isset($r['id'])&&(int)$r['id']===$oid,'concurrent settlement safely succeeds or replays');}
    $total=$wpdb->get_row($wpdb->prepare("SELECT COUNT(*) count, SUM(amount_toman) amount FROM {$wpdb->prefix}c24_settlements WHERE order_id=%d",$oid),ARRAY_A);
    check((int)$total['count']===1 && (int)$total['amount']===48000,'8 concurrent settlements record exactly one payment of 48000');
} finally {
    file_put_contents("$dir/release",'1');
    foreach([$a,$b] as $row) if($row) { $wpdb->delete($wpdb->prefix.'c24_events',['id'=>$row['event']]);$wpdb->delete($wpdb->prefix.'c24_calls',['id'=>$row['call']]); }
    if($oid){
        $wpdb->query($wpdb->prepare("DELETE d FROM {$wpdb->prefix}c24_notification_deliveries d JOIN {$wpdb->prefix}c24_events e ON e.id=d.event_id WHERE e.order_id=%d",$oid));
        foreach(['c24_events','c24_order_items','c24_settlements'] as $t)$wpdb->delete($wpdb->prefix.$t,['order_id'=>$oid]);
        $wpdb->delete($wpdb->prefix.'c24_orders',['id'=>$oid]);
    }
    $wpdb->delete($wpdb->prefix.'c24_sessions',['table_id'=>$tid]);
    $wpdb->delete($wpdb->prefix.'c24_tables',['id'=>$tid]);
    if($pid)wp_delete_post($pid,true);if($cid)wp_delete_term($cid,'c24_category');
    $wpdb->delete($wpdb->prefix.'c24_rate_limits',['bucket_hash'=>Rate_Limiter::bucket_hash($bucket)]);
    foreach(glob("$dir/*") as $file) unlink($file);rmdir($dir);
}
