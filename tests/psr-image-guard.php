<?php
// Isolated unit test for PSR image guard; no database or network required.
define('ABSPATH', __DIR__);
function add_filter(...$args) {}
function add_action(...$args) {}
function absint($value) { return abs((int) $value); }
function get_post_type($id) { return isset($GLOBALS['attachments'][$id]) ? 'attachment' : 'post'; }
function get_post_mime_type($id) { return $GLOBALS['attachments'][$id][0] ?? ''; }
function wp_get_attachment_url($id) { return $GLOBALS['attachments'][$id][1] ?? false; }
function get_attached_file($id) { return $GLOBALS['attachments'][$id][2] ?? false; }
function wp_get_image_mime($path) { return @getimagesize($path)['mime'] ?? false; }
function get_current_user_id() { return 1; }
function set_transient($key, $value, $ttl) { $GLOBALS['notices'][] = $key; }
function get_post_meta($id, $key, $single) { return $GLOBALS['old_thumbnail'] ?? 0; }
function esc_url_raw($url) { return $url; }
function wp_unslash($url) { return $url; }
function attachment_url_to_postid($url) { foreach ($GLOBALS['attachments'] as $id=>$row) { if ($row[1] === $url) return $id; } return 0; }
class CMB2_Sanitize {
    public $value;
    public $field;
    public function __construct($field, $value) { $this->field=$field; $this->value=$value; }
    public function file_list() { return is_array($this->value) ? $this->value : array(); }
    public function file() { return $this->value; }
}
class TestField {
    public $group = null;
    public $data_to_save = array();
    public $old = '';
    public $old_id = 0;
    public function id($raw) { return 'img'; }
    public function get_data($key = '') { return $key ? $this->old_id : $this->old; }
}
require dirname(__DIR__).'/inc/psr-image-guard.php';
function check($condition, $message) { if (!$condition) throw new Exception($message); echo "PASS: $message\n"; }
$png=tempnam(sys_get_temp_dir(),'psr-img');
$pdf=tempnam(sys_get_temp_dir(),'psr-pdf');
$svg=tempnam(sys_get_temp_dir(),'psr-svg');
file_put_contents($png,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
file_put_contents($pdf,"%PDF-1.7\nnot an image");
file_put_contents($svg,'<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
$GLOBALS['attachments']=array(
    1=>array('image/png','https://example.test/a.png',$png),
    2=>array('application/pdf','https://example.test/a.pdf',$pdf),
    3=>array('image/png','https://example.test/fake.png',$pdf),
    4=>array('image/svg+xml','https://example.test/a.svg',$svg),
    5=>array('image/webp','https://example.test/offloaded.webp',false)
);
$GLOBALS['notices']=array();
$manual=array('id'=>'_dci_notizia_immagine','type'=>'file','query_args'=>array('type'=>'image'),'options'=>array('url'=>true));
$document=array('id'=>'_dci_notizia_allegati','type'=>'file_list');
$mixed=array('id'=>'mixed','type'=>'file_list','query_args'=>array('type'=>array('image','video')));
$gallery=array('id'=>'_dci_notizia_gallery','type'=>'file_list','query_args'=>array('type'=>'image'));
$hidden=array('id'=>'_dci_trasparenza_immagine','type'=>'file','query_args'=>array('type'=>'image'),'options'=>array('url'=>false));
check(psr_image_guard_field_args($manual)===$manual,'Manual URL and existing options unchanged');
$svg_picker=array('id'=>'stemma_comune','type'=>'file','query_args'=>array('type'=>array('image/svg')),'options'=>array('url'=>true));
$expanded=psr_image_guard_field_args($svg_picker);
check($expanded['query_args']['type']==='image' && $expanded['options']===$svg_picker['options'],'All WordPress image types available in formerly SVG-only picker');
check(psr_image_guard_field_args($document)===$document,'Document attachment field untouched');
check(psr_image_guard_field_args($mixed)===$mixed,'Mixed media field untouched');
check(psr_image_guard_field_args($gallery)['sanitization_cb']==='psr_image_guard_sanitize','Image gallery protected');
check(psr_image_guard_field_args($hidden)['sanitization_cb']==='psr_image_guard_sanitize','Image-only hidden URL protected');
foreach (array('_dci_persona_foto','_dci_persona_pubblica_foto') as $id) {
    $photo=psr_image_guard_field_args(array('id'=>$id,'type'=>'file'));
    check($photo['query_args']['type']==='image' && !isset($photo['options']['url']),'Legacy person photo filtered without changing manual URL');
}
check(psr_image_guard_attachment(1)!==false,'PNG accepted');
check(psr_image_guard_attachment(2)===false,'PDF rejected');
check(psr_image_guard_attachment(3)===false,'PDF disguised as PNG rejected');
check(psr_image_guard_attachment(4)!==false,'Existing SVG accepted');
check(psr_image_guard_attachment(5)!==false,'Offloaded image accepted via stored MIME');
check(psr_image_guard_attachment(1,'https://example.test/a.pdf')===false,'Mismatched ID and URL rejected');
$field=new TestField();
$field->old=array(1=>wp_get_attachment_url(1));
check(psr_image_guard_sanitize(array(1=>wp_get_attachment_url(1),2=>wp_get_attachment_url(2)),$gallery,$field)===$field->old,'Invalid gallery selection preserves previous gallery');
check(count($GLOBALS['notices'])===1,'Invalid gallery selection creates notice');
check(psr_image_guard_sanitize(array(),$gallery,$field)===array(),'Gallery can be cleared');
$legacy='https://old.example.test/comune/wp-content/uploads/a.png';
$field->old=array(1=>$legacy);
check(psr_image_guard_sanitize(array(1=>$legacy),$gallery,$field)===$field->old,'Unchanged migrated gallery URL preserved');
check(psr_image_guard_sanitize(array(4=>'https://old.example.test/a.svg'),$gallery,$field)===array(4=>wp_get_attachment_url(4)),'New library selection uses canonical attachment URL');
check(psr_image_guard_sanitize(array(2=>$legacy),$gallery,$field)===$field->old,'PDF attachment ID cannot enter gallery even with image URL');
$field->old=wp_get_attachment_url(1); $field->old_id=1; $field->data_to_save=array('img_id'=>2);
check(psr_image_guard_sanitize(wp_get_attachment_url(2),$hidden,$field)===$field->old,'Invalid single image preserves previous value');
$field->data_to_save=array('img_id'=>4);
check(psr_image_guard_sanitize(wp_get_attachment_url(4),$hidden,$field)===wp_get_attachment_url(4),'Valid single image saved');
$field->old=$legacy; $field->old_id=1; $field->data_to_save=array('img_id'=>1);
check(psr_image_guard_sanitize($legacy,$hidden,$field)===$legacy,'Unchanged migrated single image URL preserved');
$field->data_to_save=array('img_id'=>4);
check(psr_image_guard_sanitize('https://old.example.test/a.svg',$hidden,$field)===wp_get_attachment_url(4),'New single image uses canonical attachment URL');
check(psr_image_guard_sanitize('',$hidden,$field)==='' && $field->data_to_save['img_id']===0,'Clearing image also clears attachment ID');
check(psr_image_guard_thumbnail(null,10,'_thumbnail_id',2)===false,'PDF as featured image rejected');
check(psr_image_guard_thumbnail(null,10,'_thumbnail_id',1)===null,'Valid featured image accepted');
check(psr_image_guard_thumbnail(null,10,'document',2)===null,'Unrelated document metadata unchanged');
unlink($png);unlink($pdf);unlink($svg);
