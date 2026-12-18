<?php 
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
$isHttps = (
    (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
);
$link = ($isHttps ? "https" : "http") . "://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '');
if(!isset($_SESSION['userdata']) && strpos($link, 'login.php') === false){
	redirect('admin/login.php');
	exit;
}
if(isset($_SESSION['userdata']) && $_SESSION['userdata']['login_type'] == 1 && strpos($link, 'login.php') !== false){
	redirect('admin/');
	exit;
}
$module = array('','admin','faculty','student');
if(isset($_SESSION['userdata']) && (strpos($link, 'index.php') !== false || strpos($link, 'admin/') !== false) && $_SESSION['userdata']['login_type'] != 1){
	$dest = isset($module[$_SESSION['userdata']['login_type']]) ? $module[$_SESSION['userdata']['login_type']] : '';
	echo "<script>alert('Access Denied!');location.replace('".base_url.$dest."');</script>";
    exit;
}
