<?php
require_once('../config.php');
class Master extends DBConnection {
	private $settings;
	public function __construct(){
		global $_settings;
		$this->settings = $_settings;
		parent::__construct();
	}
	public function __destruct(){
		parent::__destruct();
	}
	function capture_err(){
		if(!$this->conn->error)
			return false;
		else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
			return json_encode($resp);
		}
	}
	function save_service(){
		if(!msms_db_ready($this->conn)){
			return json_encode(array('status'=>'failed','msg'=>'Database connection unavailable.'));
		}
		$resp = array();
		$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
		$name = isset($_POST['name']) ? $this->conn->real_escape_string((string)$_POST['name']) : '';
		$cols = array();
		$vals = array();
		$sets = array();
		foreach($_POST as $k =>$v){
			if(!in_array($k,array('id'))){
				$safeVal = is_numeric($v) ? $v : $this->conn->real_escape_string((string)$v);
				$safeKey = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$k);
				if($safeKey === '') continue;
				$cols[] = "`{$safeKey}`";
				$vals[] = "'{$safeVal}'";
				$sets[] = "`{$safeKey}`='{$safeVal}'";
			}
		}
		if(empty($id)){
			$sql = "INSERT INTO `service_list` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
		}else{
			$sql = "UPDATE `service_list` SET " . implode(', ', $sets) . " WHERE id = '{$id}'";
		}
		$checkQry = @$this->conn->query("SELECT * FROM `service_list` where `name`='{$name}' ".($id > 0 ? " and id != '{$id}'" : ""));
		$check = msms_has_result($checkQry) ? $checkQry->num_rows : 0;
		if($check > 0){
			$resp['status'] = 'failed';
			$resp['msg'] = "Service Name Already Exists.";
		}else{
			$save = $this->conn->query($sql);
			if($save){
				$rid = !empty($id) ? $id : $this->conn->insert_id;
				$resp['status'] = 'success';
				$resp['id'] = $rid;
				if(empty($id))
					$resp['msg'] = "Service details was successfully added.";
				else
					$resp['msg'] = "Service details was successfully updated.";
			}else{
				$resp['status'] = 'failed';
				$resp['msg'] = "An error occured.";
				$resp['err'] = $this->conn->error."[{$sql}]";
			}
		}
		if($resp['status'] =='success')
		$this->settings->set_flashdata('success',$resp['msg']);
		return json_encode($resp);
	}
	function delete_service(){
		if(!msms_db_ready($this->conn)){
			return json_encode(array('status'=>'failed','error'=>'Database connection unavailable.'));
		}
		$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
		$del = $this->conn->query("DELETE FROM `service_list` where id = '{$id}'");
		$resp = array();
		if($del){
			$resp['status'] = 'success';
			$this->settings->set_flashdata('success',"Service has successfully deleted.");
		}else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
		}
		return json_encode($resp);
	}
	function save_appointment(){
		if(!msms_db_ready($this->conn)){
			return json_encode(array('status'=>'failed','msg'=>'Database connection unavailable.'));
		}
		$resp = array();
		$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
		$service_id = isset($_POST['service_id']) && is_array($_POST['service_id']) ? $_POST['service_id'] : array();
		$cost = isset($_POST['cost']) && is_array($_POST['cost']) ? $_POST['cost'] : array();
		$cols = array();
		$vals = array();
		$sets = array();
		foreach($_POST as $k =>$v){
			if(!in_array($k,array('id')) && !is_array($_POST[$k])){
				$safeVal = is_numeric($v) ? $v : $this->conn->real_escape_string((string)$v);
				$safeKey = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$k);
				if($safeKey === '') continue;
				$cols[] = "`{$safeKey}`";
				$vals[] = "'{$safeVal}'";
				$sets[] = "`{$safeKey}`='{$safeVal}'";
			}
		}
		if(empty($id)){
			$sql = "INSERT INTO `appointment_list` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
		}else{
			$sql = "UPDATE `appointment_list` SET " . implode(', ', $sets) . " WHERE id = '{$id}'";
		}
		$save = $this->conn->query($sql);
		if($save){
			$aid = !empty($id) ? $id : $this->conn->insert_id;
			$resp['status'] = 'success';
			if(empty($id))
				$resp['msg'] = "Appointment was successfully submit.";
			else
				$resp['msg'] = "Appointment details was successfully updated.";
			$data = "";
			foreach($service_id as $k=> $v){
				$sid = (int)$v;
				$scost = isset($cost[$k]) ? (float)$cost[$k] : 0;
				if(!empty($data)) $data .= ", ";
				$data .= "('{$aid}', '{$sid}', '{$scost}')";
			}
			if(!empty($data)){
				$this->conn->query("DELETE FROM `appointment_service` where `appointment_id` = '{$aid}'");
				$this->conn->query("INSERT INTO `appointment_service` (`appointment_id`, `service_id`, `cost`) VALUES {$data} ");
			}
		}else{
			$resp['status'] = 'failed';
			$resp['msg'] = "An error occured.";
			$resp['err'] = $this->conn->error."[{$sql}]";
		}
		if($resp['status'] =='success')
		$this->settings->set_flashdata('success',$resp['msg']);
		return json_encode($resp);
	}
	function delete_appointment(){
		if(!msms_db_ready($this->conn)){
			return json_encode(array('status'=>'failed','error'=>'Database connection unavailable.'));
		}
		$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
		@$this->conn->query("DELETE FROM `appointment_service` where `appointment_id` = '{$id}'");
		$del = $this->conn->query("DELETE FROM `appointment_list` where id = '{$id}'");
		$resp = array();
		if($del){
			$resp['status'] = 'success';
			$this->settings->set_flashdata('success',"Appointment has successfully deleted.");
		}else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
		}
		return json_encode($resp);
	}
	function verify_appointment(){
		if(!msms_db_ready($this->conn)){
			return json_encode(array('status'=>'failed','error'=>'Database connection unavailable.'));
		}
		$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
		$update = $this->conn->query("UPDATE `appointment_list` set `status` = 1 where id = '{$id}'");
		$resp = array();
		if($update){
			$resp['status'] = 'success';
			$this->settings->set_flashdata('success',"Appointment has successfully verified.");
		}else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
		}
		return json_encode($resp);
	}
}

$Master = new Master();
$action = !isset($_GET['f']) ? 'none' : strtolower($_GET['f']);
$sysset = new SystemSettings();
switch ($action) {
	case 'save_service':
		echo $Master->save_service();
	break;
	case 'delete_service':
		echo $Master->delete_service();
	break;
	case 'save_appointment':
		echo $Master->save_appointment();
	break;
	case 'delete_appointment':
		echo $Master->delete_appointment();
	break;
	case 'verify_appointment':
		echo $Master->verify_appointment();
	break;
	default:
		break;
}
?>
