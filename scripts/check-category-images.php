<?php
/** Task 32 category image integration checks; disposable fixtures only. */
require '/var/www/html/wp-load.php';
use Cafe24\Catalog\Categories;
use Cafe24\Catalog\Dto;
use Cafe24\Catalog\Revision;
use Cafe24\Post_Types;

function verify32($ok, $label) {
    if (!$ok) { throw new RuntimeException($label); }
    echo "PASS $label\n";
}
function request32($method, $path, $body = array()) {
    $r = new WP_REST_Request($method, '/cafe24/v1/' . $path);
    $r->set_header('Content-Type', 'application/json');
    $r->set_body(wp_json_encode($body));
    return rest_do_request($r);
}
$admin = get_users(array('role' => 'administrator', 'number' => 1))[0];
wp_set_current_user($admin->ID);
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce('wp_rest');
$images = get_posts(array('post_type'=>'attachment','post_mime_type'=>'image','post_status'=>'inherit','numberposts'=>1,'fields'=>'ids'));
$image = (int)($images[0] ?? 0);
verify32($image > 0, 'existing local image fixture available');
$other = wp_insert_attachment(array('post_title'=>'Task32 temporary text','post_mime_type'=>'text/plain','post_status'=>'inherit'));
$id = 0;
try {
    $revision = Revision::current();
    $created = request32('POST','admin/categories',array('name_fa'=>'آزمون موقت تصویر دسته','image_id'=>$image,'active'=>true));
    $data = $created->get_data();
    $id = (int)($data['data']['id'] ?? 0);
    verify32($id > 0 && $data['data']['image_id'] === $image,'REST create category image');
    verify32(!empty(Dto::category_public(get_term($id,Post_Types::CATEGORY))['image']['url']),'public image DTO');
    $patched = Categories::update($id,array('sort_order'=>42));
    verify32($patched['image_id'] === $image,'unrelated PATCH preserves image');
    foreach (array($other,999999,'https://invalid.example/image.png',-1) as $bad) {
        $result = Categories::update($id,array('image_id'=>$bad));
        verify32(is_wp_error($result),'invalid attachment rejected');
    }
    verify32(Categories::get_admin($id)['image_id'] === $image,'rejected PATCH preserves image');
    $cleared = Categories::update($id,array('image_id'=>null));
    verify32($cleared['image_id'] === null && $cleared['image'] === null,'explicit null clears image');
    verify32(Revision::current() > $revision,'catalog cache revision changes');
    wp_set_current_user(0);
    unset($_SERVER['HTTP_X_WP_NONCE']);
    verify32(in_array(request32('PATCH','admin/categories/'.$id,array('image_id'=>$image))->get_status(),array(401,403),true),'anonymous image write denied');
} finally {
    wp_set_current_user($admin->ID);
    if ($id) { Categories::delete($id); }
    wp_delete_attachment($other,true);
}
echo "Category image checks passed\n";
