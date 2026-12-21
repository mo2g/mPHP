<?php
/*
作者:moyancheng
创建时间:2013-05-13
最后更新时间:2026-12-21
功能:文件上传
用法:
<form enctype="multipart/form-data" action="" method="post">
<input name="file" type="file"><br>
<input type="submit" name="submit" value="上传文件">
</form>
$file = new uploadModel('file', '/tmp/1.jpg');
$file->save();                       // 显式校验并保存
if( $file->error() !== true ) { ... }
多文件：name 使用 file[]，$save_name 传数组。
*/
class uploadModel {
	public $info = array();
	public $error = array();//错误代码
	public $error_msg = array(
		0 => '上传文件成功',
		1 => '上传文件体积过大，错误码：1',//上传的文件超过了 php.ini 中 upload_max_filesize 选项限制的值。
		2 => '上传文件体积过大，错误码：2',//上传文件的大小超过了 HTML 表单中 MAX_FILE_SIZE 选项指定的值。
		3 => '上传文件意外丢失，错误码：3',//文件只有部分被上传。
		4 => '上传文件为空',				//上传队列为空。
		5 => '上传文件体积为空',			//上传文件大小为0.
		100 => '不合法的上传渠道，错误码100',
		101 => '上传文件类型不合法，错误码101',
		102 => '上传文件体积超出限制，错误码102',
		103 => '上传文件保存过程发生意外错误，错误码103',
	);
	
	public $save_name = array();//文件保存名
	public $safe_type = array(
		//jpg文件
		'image/jpeg',
		'image/jpg',
		'image/jpe',
		'image/pjpeg',
		//gif
		'image/gif',
		//png
		'image/png',
		'image/x-png',
		//zip文件
		'application/zip',
		'application/x-zip-compressed',
		//rar / 7z / txt（文章附件等场景）
		'application/x-rar',
		'application/x-rar-compressed',
		'application/vnd.rar',
		'application/x-7z-compressed',
		'text/plain',
		
		'application/pdf',
		'application/msword',// doc
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document',//docx
		'application/vnd.ms-excel',//xls
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',//xlsx
		'application/vnd.ms-powerpoint',//ppt
		'application/vnd.openxmlformats-officedocument.presentationml.presentation',//pptx
	);//安全类型
	// 扩展名 => 允许的真实 MIME（office 系列本质为 zip，兼容 finfo 识别为 application/zip）
	public $safe_ext = array(
		'jpg'  => array('image/jpeg','image/pjpeg'),
		'jpeg' => array('image/jpeg','image/pjpeg'),
		'jpe'  => array('image/jpeg','image/jpe'),
		'gif'  => array('image/gif'),
		'png'  => array('image/png','image/x-png'),
		'zip'  => array('application/zip','application/x-zip-compressed'),
		'rar'  => array('application/x-rar','application/x-rar-compressed','application/vnd.rar'),
		'7z'   => array('application/x-7z-compressed'),
		'txt'  => array('text/plain'),
		'pdf'  => array('application/pdf'),
		'doc'  => array('application/msword'),
		'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/zip'),
		'xls'  => array('application/vnd.ms-excel'),
		'xlsx' => array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip'),
		'ppt'  => array('application/vnd.ms-powerpoint'),
		'pptx' => array('application/vnd.openxmlformats-officedocument.presentationml.presentation','application/zip'),
	);
	public $safe_size;//安全上传文件大小
	public $file;
	public $files = array();
	
	public function __construct($key,$save_name,$safe_size = 5242880) {
		$this->files = isset($_FILES[$key]) && is_array($_FILES[$key]) ? $_FILES[$key] : array(
			'name' => array(''), 'type' => array(''), 'tmp_name' => array(''), 'error' => array(4), 'size' => array(0),
		);
		if( !is_array($save_name) ) $this->save_name[] = $save_name;
		else $this->save_name = $save_name;
		$this->safe_size = $safe_size;
		$this->getInfo();
	}
	
	/*
	获取上传文件信息（name/type/tmp_name/error/size 统一归一化为数组）
	*/
	public function getInfo() {
		$arrFiles = $this->files;
		foreach($arrFiles as $key => $data) {
			if( is_array($data) ) {
				foreach($data as $val) {
					$this->info[$key][] = $val;
				}
			} else {
				$this->info[$key][0] = $data;
			}
		}
		return $arrFiles;
	}

	private function fail($index, $code, $finfo = null) {
		$this->error[$index] = $code;
		if( $finfo ) finfo_close($finfo);
		return false;
	}
	
	/*
	检测上传文件合法性
	*/
	public function check() {
		$this->error = array();
		$info = $this->info;
		if( empty($info['name']) ) return $this->fail(0, 4);
		$finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;

		foreach( $info['name'] as $i => $name ) {
			//上传错误码检测
			$err = isset($info['error'][$i]) ? (int)$info['error'][$i] : 4;
			if( $err !== 0 ) return $this->fail($i, $err, $finfo);

			//上传渠道检测
			$tmp = isset($info['tmp_name'][$i]) ? $info['tmp_name'][$i] : '';
			if( !is_uploaded_file($tmp) ) return $this->fail($i, 100, $finfo);

			//上传文件大小检测
			$size = isset($info['size'][$i]) ? (int)$info['size'][$i] : 0;
			if( $size === 0 ) return $this->fail($i, 5, $finfo);
			if( $size > $this->safe_size ) return $this->fail($i, 102, $finfo);

			//上传文件类型检测：finfo 真实 MIME + 扩展名与 MIME 一致
			$detected = $finfo ? finfo_file($finfo, $tmp) : (isset($info['type'][$i]) ? $info['type'][$i] : '');
			if( !in_array($detected, $this->safe_type, true) ) return $this->fail($i, 101, $finfo);
			$ext = strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
			if( !isset($this->safe_ext[$ext]) || !in_array($detected, $this->safe_ext[$ext], true) ) {
				return $this->fail($i, 101, $finfo);
			}
		}
		if( $finfo ) finfo_close($finfo);
		return true;
	}
	
	/*
	保存上传文件
	*/
	public function save() {
		$this->error = array();
		if( $this->check() ) {
			foreach( $this->info['tmp_name'] as $key => $tmp_name ) {
				$target = isset($this->save_name[$key]) ? $this->save_name[$key] : '';
				if( $target === '' || !move_uploaded_file($tmp_name, $target) ) {
					$this->error[$key] = 103;
					break;
				}
			}
		}
		return $this->error();
	}
	
	/**
	* 获取文件扩展名
	* @return string
	*/
	public function getFileExt() {
		$name = isset($this->info['name'][0]) ? $this->info['name'][0] : '';
		return $name ? strtolower( strrchr( $name , '.' ) ) : '';
	}
	
	/*
	错误提示
	*/
	public function error() {
		$info = $this->info;
		$error = $this->error;
		$error_msg = $this->error_msg;
		foreach($error as $key => $val) {
			if( $val !== 0 ) {
				$name = isset($info['name'][$key]) ? $info['name'][$key] : '';
				$msg = isset($error_msg[$val]) ? $error_msg[$val] : $error_msg[103];
				return "{$name}:{$msg}";
			}
		}
		return true;
	}
	
}
