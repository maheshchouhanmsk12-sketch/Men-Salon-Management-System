<?php 
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
if(isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https')
    $link = "https";
elseif(isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') 
    $link = "https"; 
else
    $link = "http"; 
$link .= "://"; 
$link .= $_SERVER['HTTP_HOST'] ?? 'localhost'; 
$link .= $_SERVER['REQUEST_URI'] ?? '/';
if(!isset($_SESSION['userdata']) && !strpos($link, 'login.php') && !strpos($link, 'register.php')){
	redirect('admin/login.php');
}
if(isset($_SESSION['userdata']) && strpos($link, 'login.php')){
	redirect('admin/index.php');
}
$module = array('','admin/index.php','faculty','student');
if(isset($_SESSION['userdata']) && (strpos($link, 'index.php') || strpos($link, 'admin/')) && (!isset($_SESSION['userdata']['login_type']) || $_SESSION['userdata']['login_type'] != 1)){
	$targetModule = isset($_SESSION['userdata']['login_type'], $module[$_SESSION['userdata']['login_type']]) ? $module[$_SESSION['userdata']['login_type']] : 'index.php';
	echo "<script>alert('Access Denied!');location.replace('".base_url.$targetModule."');</script>";
    exit;
}
?>
