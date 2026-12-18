<?php
require_once('../config.php');
Class Zone extends DBConnection {
	private $settings;
	public function __construct(){
		global $_settings;
		$this->settings = $_settings;
		parent::__construct();
	}
	public function __destruct(){
		parent::__destruct();
	}
	public function save_zone(){
		extract($_POST);
		$data = '';
		$cols = array();
		$vals = array();
		foreach($_POST as $k => $v){
			if($k != 'id'){
				$vEsc = $this->conn->real_escape_string($v);
				if(!empty($data)) $data .=" , ";
				$data .= " `{$k}` = '{$vEsc}' ";
				$cols[] = "`{$k}`";
				$vals[] = "'{$vEsc}'";
			}
		}
		$codeEsc = $this->conn->real_escape_string($code);
		if(empty($id)){
			$chk = $this->conn->query("SELECT * FROM barangay_list where code = '$codeEsc' ")->num_rows;
			if($chk > 0){
				return 3;
			}else{
				$qry = $this->conn->query("INSERT INTO barangay_list (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")");
				if($qry){
					$this->settings->set_flashdata('success','zone successfully saved.');
					return 1;
				}else{
					return "INSERT INTO barangay_list set {$data}";
				}
			}

		}else{
			$chk = $this->conn->query("SELECT * FROM barangay_list where code = '$code' and id != $id")->num_rows;
			if($chk > 0){
				return 3;
			}else{
				$qry = $this->conn->query("UPDATE barangay_list set $data where id = {$id}");
				if($qry){
					$this->settings->set_flashdata('success','zone successfully updated.');
					return 1;
				}else{
					return "INSERT INTO barangay_list set {$data}";
				}
			}
			
		}
	}
	public function delete_zone(){
		extract($_POST);
		$qry = $this->conn->query("DELETE FROM barangay_list where id = $id");
		if($qry){
			$this->settings->set_flashdata('success','zone successfully deleted.');
			return 1;
		}else{
			return false;
		}
	}
}

$zone = new Zone();
$action = !isset($_GET['f']) ? 'none' : strtolower($_GET['f']);
switch ($action) {
	case 'save':
		echo $zone->save_zone();
	break;
	case 'delete':
		echo $zone->delete_zone();
	break;
	default:
		// echo $sysset->index();
		break;
}