<?php
/** Real WordPress + CMB2 integration; use only the disposable CI database. */
if (!defined('ABSPATH') || !(defined('WP_CLI') && WP_CLI)) { exit(1); }
function psr_img_real_assert($condition,$label) {
    if (!$condition) { throw new RuntimeException($label); }
    echo "PASS: $label\n";
}
psr_img_real_assert(function_exists('psr_image_guard_sanitize') && function_exists('new_cmb2_box'),'Real theme and CMB2 image guard loaded');
$user=get_user_by('login','ci_admin');
wp_set_current_user($user->ID);
$post=wp_insert_post(array('post_type'=>'post','post_status'=>'draft','post_title'=>'Image integration'),true);
psr_img_real_assert(is_int($post) && $post>0,'Fixture post created');
$ids=array();
try {
    foreach (array(
        'png'=>array('image/png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')),
        'pdf'=>array('application/pdf',"%PDF-1.4\n1 0 obj <</Type/Catalog>> endobj\n%%EOF"),
    ) as $ext=>$fixture) {
        $uploaded=wp_upload_bits('psr-image-ci.'.$ext,null,$fixture[1]);
        psr_img_real_assert(empty($uploaded['error']) && is_file($uploaded['file']),'Fixture '.$ext.' uploaded');
        $id=wp_insert_attachment(array('post_title'=>'CI '.$ext,'post_status'=>'inherit','post_mime_type'=>$fixture[0]),$uploaded['file'],$post,true);
        psr_img_real_assert(is_int($id) && $id>0,'Fixture attachment '.$ext.' registered');
        $ids[$ext]=$id;
    }
    $image=$ids['png']; $pdf=$ids['pdf'];
    $image_url=wp_get_attachment_url($image); $pdf_url=wp_get_attachment_url($pdf);
    $old_url='https://old.example.test/comune/wp-content/uploads/old.png';
    $box=new_cmb2_box(array('id'=>'psr_ci_img_box','title'=>'Image guard test','object_types'=>array('post')));
    $box->add_field(array('id'=>'psr_ci_gallery','name'=>'Gallery','type'=>'file_list','query_args'=>array('type'=>'image')));
    $box->add_field(array('id'=>'psr_ci_image','name'=>'Image','type'=>'file','query_args'=>array('type'=>'image'),'options'=>array('url'=>false)));
    $box->add_field(array('id'=>'psr_ci_manual','name'=>'Manual URL','type'=>'file','query_args'=>array('type'=>'image')));
    $box->add_field(array('id'=>'psr_ci_documents','name'=>'Documents','type'=>'file_list'));
    $save=static function($gallery,$single,$single_id,$manual) use ($box,$post,$pdf,$pdf_url) {
        $box->save_fields($post,'post',array('psr_ci_gallery'=>$gallery,'psr_ci_image'=>$single,'psr_ci_image_id'=>$single_id,'psr_ci_manual'=>$manual,'psr_ci_documents'=>array($pdf=>$pdf_url)));
    };
    $manual_url='https://external.example.test/images/logo.png';
    $save(array($image=>$image_url),$image_url,$image,$manual_url);
    psr_img_real_assert(get_post_meta($post,'psr_ci_gallery',true)===array($image=>$image_url),'Real CMB2 saves image gallery');
    psr_img_real_assert(get_post_meta($post,'psr_ci_image',true)===$image_url && (int)get_post_meta($post,'psr_ci_image_id',true)===$image,'Real CMB2 saves image and supporting ID');
    psr_img_real_assert(get_post_meta($post,'psr_ci_manual',true)===$manual_url,'Manual URL unchanged');
    psr_img_real_assert(get_post_meta($post,'psr_ci_documents',true)===array($pdf=>$pdf_url),'PDF document field unaffected');
    update_post_meta($post,'psr_ci_gallery',array($image=>$old_url));
    update_post_meta($post,'psr_ci_image',$old_url);
    $save(array($image=>$old_url),$old_url,$image,$manual_url);
    psr_img_real_assert(get_post_meta($post,'psr_ci_gallery',true)===array($image=>$old_url) && get_post_meta($post,'psr_ci_image',true)===$old_url,'Previously stored migrated URLs preserved');
    $save(array($pdf=>$pdf_url),$pdf_url,$pdf,$manual_url);
    psr_img_real_assert(get_post_meta($post,'psr_ci_gallery',true)===array($image=>$old_url) && get_post_meta($post,'psr_ci_image',true)===$old_url && (int)get_post_meta($post,'psr_ci_image_id',true)===$image,'Invalid new PDF preserves old image and supporting ID');
    $save(array($image=>$image_url),$image_url,$image,$manual_url);
    psr_img_real_assert(get_post_meta($post,'psr_ci_gallery',true)===array($image=>$image_url) && get_post_meta($post,'psr_ci_image',true)===$image_url,'Selecting image again uses canonical library URL');
    $save(array(),'',$image,$manual_url);
    psr_img_real_assert(get_post_meta($post,'psr_ci_gallery',true)==='' && get_post_meta($post,'psr_ci_image',true)==='' && (int)get_post_meta($post,'psr_ci_image_id',true)===0,'Removing image and gallery clears their metadata');
} finally {
    foreach ($ids as $id) { wp_delete_attachment($id,true); }
    wp_delete_post($post,true);
    delete_transient('psr_image_guard_'.$user->ID);
}
echo "REAL WORDPRESS IMAGE INTEGRATION PASSED\n";
