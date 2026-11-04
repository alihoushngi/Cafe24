<?php
/** Local disposable fixtures only: docker compose exec -T wordpress php /scripts/check-task38.php */
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( PHP_SAPI !== 'cli' || wp_parse_url(home_url(), PHP_URL_HOST) !== 'localhost' ) { throw new RuntimeException('Local CLI fixtures only'); }
use Cafe24\Catalog\Products;
use Cafe24\Catalog\Categories;
use Cafe24\Orders\Orders;
use Cafe24\Security\Guest_Session;
use Cafe24\Security\Origin;
use Cafe24\Tables\Tables;
function check38($ok, $label) { if (!$ok) throw new RuntimeException($label); echo "PASS $label\n"; }
global $wpdb;
$settings = get_option('cafe24_settings'); update_option('cafe24_settings',array_merge($settings,['open'=>true,'item_quantity_limit'=>5]));
$category = Categories::create(['name_fa'=>'Fixture38-'.wp_generate_password(8,false),'active'=>true]);
$product = Products::create(['name_fa'=>'Fixture38','price_toman'=>100,'categories'=>[$category['id']],'status'=>'publish','available'=>true]);
$table = Tables::create(['label'=>'Fixture38','active'=>true]);
$ids=[]; $users=[];
try {
 $revision=\Cafe24\Catalog\Revision::current();
 $request=new WP_REST_Request('PATCH'); $request->set_header('Content-Type','application/json'); $request->set_body(wp_json_encode(['item_quantity_limit'=>7]));
 \Cafe24\Rest_Settings::patch($request);
 check38(\Cafe24\Catalog\Dto::quantity_limit($product['id'])===7 && \Cafe24\Catalog\Revision::current()>$revision,'global cap invalidates catalog cache');
 update_option('cafe24_settings',array_merge($settings,['open'=>true,'item_quantity_limit'=>5]));
 $_SERVER['HTTP_ORIGIN']=Origin::site_origin();
 $session=Guest_Session::create_for_table($table['id']);
 Guest_Session::set_cookie($session['secret'],time()+3600); $_SERVER['HTTP_X_CAFE24_CSRF']=$session['csrf_token'];
 $item=['product_id'=>$product['id'],'quantity'=>3,'expected_unit_price_toman'=>100];
 $error=Orders::create_from_guest(['items'=>[$item,$item]],'limit38-'.wp_generate_password(8,false));
 check38(is_wp_error($error) && $error->get_error_code()==='quantity_limit','duplicate lines cannot bypass aggregate limit');
 $changed=Products::update($product['id'],['quantity_limit'=>8]); check38($changed['quantity_limit']===8,'per product override');
 $create_key='create38-'.wp_generate_password(8,false);
 $create_body=['items'=>[$item,$item]];
 $result=Orders::create_from_guest($create_body,$create_key);
 check38(!is_wp_error($result),'override permits six'); $o=$result['order']; $ids[]=$o['id'];
 check38(!array_key_exists('settlement',$o),'guest create omits settlement');
 check38(is_wp_error(Products::update($product['id'],['quantity_limit'=>0])),'invalid product limit rejected');
 check38(Products::update($product['id'],['quantity_limit'=>null])['quantity_limit']===5,'clear override restores global');
 $body=['version'=>1,'items'=>[array_merge($item,['quantity'=>2])],'note'=>'edited'];
 $edit=Orders::edit_from_guest($o['public_code'],$body); check38(!is_wp_error($edit) && $edit['version']===2 && $edit['total_toman']===200,'owner edits before preparation');
 check38(!array_key_exists('settlement',$edit),'guest edit omits settlement');
 check38(is_wp_error(Orders::edit_from_guest($o['public_code'],$body)),'stale edit rejected');
 $other=Guest_Session::create_for_table($table['id']); Guest_Session::set_cookie($other['secret'],time()+3600); $_SERVER['HTTP_X_CAFE24_CSRF']=$other['csrf_token'];
 $error=Orders::edit_from_guest($o['public_code'],array_merge($body,['version'=>2])); check38(is_wp_error($error) && $error->get_error_code()==='not_found','other session cannot edit');
 Guest_Session::set_cookie($session['secret'],time()+3600); $_SERVER['HTTP_X_CAFE24_CSRF']=$session['csrf_token'];
 $admin=get_users(['role'=>'administrator','number'=>1])[0]; wp_set_current_user($admin->ID); $_SERVER['HTTP_X_WP_NONCE']=wp_create_nonce('wp_rest');
 $accepted=Orders::update_status($o['id'],'accepted',2); $prepared=Orders::update_status($o['id'],'preparing',$accepted['version']);
 $error=Orders::edit_from_guest($o['public_code'],array_merge($body,['version'=>$prepared['version']])); check38(is_wp_error($error) && $error->get_error_code()==='invalid_transition','preparation blocks edits');
 $settle=Orders::settle($o['id'],'cash',$prepared['version']); check38(!is_wp_error($settle),'settle active card before serving');
 check38(isset($settle['order']['settlement']['method']),'staff settle keeps settlement metadata');
 $version=$settle['order']['version'];
 Guest_Session::set_cookie($session['secret'],time()+3600); $_SERVER['HTTP_X_CAFE24_CSRF']=$session['csrf_token']; wp_set_current_user(0);
 $replay=Orders::create_from_guest($create_body,$create_key);
 check38(!is_wp_error($replay) && empty($replay['created']) && !array_key_exists('settlement',$replay['order']),'guest POST replay strips settlement');
 $rest_req=new WP_REST_Request('POST'); $rest_req->set_header('Idempotency-Key',$create_key); $rest_req->set_header('Content-Type','application/json'); $rest_req->set_body(wp_json_encode($create_body));
 $rest=\Cafe24\Rest_Orders::create($rest_req);
 check38(!is_wp_error($rest) && !array_key_exists('settlement',$rest->get_data()['data']),'Rest_Orders create replay strips settlement');
 $by_code=Orders::get_for_guest_by_code($o['public_code']); check38(!is_wp_error($by_code) && !array_key_exists('settlement',$by_code),'guest GET by code strips settlement');
 wp_set_current_user($admin->ID); $_SERVER['HTTP_X_WP_NONCE']=wp_create_nonce('wp_rest');
 $denied=wp_insert_user(['user_login'=>'denied38_'.wp_generate_password(8,false),'user_pass'=>wp_generate_password(32),'role'=>'waiter']); $users[]=$denied;
 wp_set_current_user($denied); $_SERVER['HTTP_X_WP_NONCE']=wp_create_nonce('wp_rest'); check38(is_wp_error(Orders::delete_order($o['id'],$version)),'ordinary waiter cannot delete');
 foreach (['blumy','mohammadnikkar'] as $login) {
  $u=get_user_by('login',$login); if (!$u) { $id=wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(32),'role'=>'waiter']); $users[]=$id; } else $id=$u->ID;
  wp_set_current_user($id); $_SERVER['HTTP_X_WP_NONCE']=wp_create_nonce('wp_rest'); check38(Orders::can_delete(),"$login allowed");
 }
 check38(is_wp_error(Orders::delete_order($o['id'],1)),'stale delete does not erase order');
 add_filter('cafe24_events_force_fail','__return_true'); check38(is_wp_error(Orders::delete_order($o['id'],$version)),'audit failure rolls back deletion'); remove_filter('cafe24_events_force_fail','__return_true');
 check38(!is_wp_error(Orders::get_dto($o['id'])),'order retained after failed audit');
 $deleted=Orders::delete_order($o['id'],$version); check38(!is_wp_error($deleted),'named account deletes order');
 foreach (['c24_orders'=>'id','c24_order_items'=>'order_id','c24_settlements'=>'order_id'] as $t=>$key) check38(0===(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}$t WHERE $key=%d",$o['id'])),"removed $t");
 check38(1===(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}c24_events WHERE order_id=%d AND type='order_deleted'",$o['id'])),'deletion audit retained');
} finally {
 foreach ($ids as $id) { $events=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}c24_events WHERE order_id=%d",$id)); foreach($events as $event) $wpdb->delete($wpdb->prefix.'c24_notification_deliveries',['event_id'=>$event]); foreach(['c24_events','c24_order_items','c24_settlements'] as $t) $wpdb->delete($wpdb->prefix.$t,['order_id'=>$id]); $wpdb->delete($wpdb->prefix.'c24_orders',['id'=>$id]); }
 $wpdb->delete($wpdb->prefix.'c24_sessions',['table_id'=>$table['id']]); $wpdb->delete($wpdb->prefix.'c24_tables',['id'=>$table['id']]);
 wp_delete_post($product['id'],true); wp_delete_term($category['id'],'c24_category'); foreach($users as $id) wp_delete_user($id); update_option('cafe24_settings',$settings);
}
