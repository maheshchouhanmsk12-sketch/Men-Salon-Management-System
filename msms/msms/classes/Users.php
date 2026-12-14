<?php
require_once('../config.php');
class Users extends DBConnection {
	private $settings;
	public function __construct(){
		global $_settings;
		$this->settings = $_settings;
		parent::__construct();
	}
	public function __destruct(){
		parent::__destruct();
	}
	public function save_users(){
		if(!msms_db_ready($this->conn)){
			return 2;
		}
		if(!isset($_POST['status']) && $this->settings->userdata('login_type') == 1){
			$_POST['status'] = 1;
			$_POST['type'] = 2;
		}
		$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
		$username = isset($_POST['username']) ? $this->conn->real_escape_string((string)$_POST['username']) : '';
		$password = isset($_POST['password']) ? (string)$_POST['password'] : '';
		$oldpassword = $_POST['oldpassword'] ?? null;
		$resp = array('msg' => '');
		if($oldpassword !== null){
			if(md5($oldpassword) != $this->settings->userdata('password')){
				return 4;
			}
		}
		$chkQry = @$this->conn->query("SELECT * FROM `users` where username ='{$username}' ".($id>0? " and id!= '{$id}' " : ""));
		$chk = msms_has_result($chkQry) ? $chkQry->num_rows : 0;
		if($chk > 0){
			return 3;
		}
		$cols = array();
		$vals = array();
		$sets = array();
		foreach($_POST as $k => $v){
			if(in_array($k,array('firstname','middlename','lastname','username','type'))){
				$safeV = $this->conn->real_escape_string((string)$v);
				$cols[] = "`{$k}`";
				$vals[] = "'{$safeV}'";
				$sets[] = "`{$k}` = '{$safeV}'";
			}
		}
		if(!empty($password)){
			$passwordHash = md5($password);
			$cols[] = "`password`";
			$vals[] = "'{$passwordHash}'";
			$sets[] = "`password` = '{$passwordHash}'";
		}

		if(empty($id)){
			$qry = $this->conn->query("INSERT INTO `users` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")");
			if($qry){
				$id = $this->conn->insert_id;
				$this->settings->set_flashdata('success','User Details successfully saved.');
				$resp['status'] = 1;
			}else{
				$resp['status'] = 2;
			}
		}else{
			$qry = $this->conn->query("UPDATE `users` SET " . implode(' , ', $sets) . " WHERE id = {$id}");
			if($qry){
				$this->settings->set_flashdata('success','User Details successfully updated.');
				if($id == $this->settings->userdata('id')){
					foreach($_POST as $k => $v){
						if($k != 'id' && $k != 'password'){
							$this->settings->set_userdata($k,$v);
						}
					}
				}
				$resp['status'] = 1;
			}else{
				$resp['status'] = 2;
			}
		}
		
		if(isset($_FILES['img']) && $_FILES['img']['tmp_name'] != ''){
			$fname = 'uploads/avatar-'.$id.'.png';
			$dir_path = base_app . $fname;
			$upload = $_FILES['img']['tmp_name'];
			$type = function_exists('mime_content_type') ? mime_content_type($upload) : ($_FILES['img']['type'] ?? '');
			$allowed = array('image/png','image/jpeg');
			if(!in_array($type,$allowed)){
				$resp['msg'].=" But Image failed to upload due to invalid file type.";
			}else{
				$new_height = 200; 
				$new_width = 200; 
		
				list($width, $height) = getimagesize($upload);
				$t_image = imagecreatetruecolor($new_width, $new_height);
				imagealphablending( $t_image, false );
				imagesavealpha( $t_image, true );
				$gdImg = ($type == 'image/png')? imagecreatefrompng($upload) : imagecreatefromjpeg($upload);
				if($gdImg){
					imagecopyresampled($t_image, $gdImg, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
					if(is_file($dir_path))
						unlink($dir_path);
					$uploaded_img = imagepng($t_image,$dir_path);
					imagedestroy($gdImg);
					imagedestroy($t_image);
				}else{
					$resp['msg'].=" But Image failed to upload due to unknown reason.";
				}
			}
			if(isset($uploaded_img) && $uploaded_img){
				$avatarVer = $fname . '?v=' . time();
				$this->conn->query("UPDATE users set `avatar` = '{$avatarVer}' where id = '{$id}' ");
				if($id == $this->settings->userdata('id')){
					$this->settings->set_userdata('avatar',$avatarVer);
				}
			}
		}
		if(!empty($resp['msg']))
			$this->settings->set_flashdata('success',$resp['msg']);
		return $resp['status'];
	}
	public function delete_users(){
		if(!msms_db_ready($this->conn)){
			return json_encode(array('status'=>'failed'));
		}
		$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
		$avatarQry = @$this->conn->query("SELECT avatar FROM users where id = '{$id}'");
		$avatarRow = msms_has_result($avatarQry) ? $avatarQry->fetch_array() : null;
		$avatar = $avatarRow['avatar'] ?? '';
		$qry = $this->conn->query("DELETE FROM users where id = $id");
		$resp = array();
		if($qry){
			$avatar = explode("?",$avatar)[0];
			$this->settings->set_flashdata('success','User Details successfully deleted.');
			if($avatar !== '' && is_file(base_app.$avatar))
				unlink(base_app.$avatar);
			$resp['status'] = 'success';
		}else{
			$resp['status'] = 'failed';
		}
		return json_encode($resp);
	}
	public function verify_user(){
		if(!msms_db_ready($this->conn)){
			return json_encode(array('status'=>'failed'));
		}
		$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
		$update = $this->conn->query("UPDATE `users` set `status` = 1 where id = $id");
		$resp = array();
		if($update){
			$this->settings->set_flashdata('success','User has successfully verified.');
			$resp['status'] = 'success';
		}else{
			$resp['status'] = 'failed';
		}
		return json_encode($resp);
	}
}

$users = new Users();
$action = !isset($_GET['f']) ? 'none' : strtolower($_GET['f']);
switch ($action) {
	case 'save':
		echo $users->save_users();
	break;
	case 'delete':
		echo $users->delete_users();
	break;
	case 'verify_user':
		echo $users->verify_user();
	break;
	default:
		break;
}
?>
