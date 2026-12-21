<?php
/*
作者:moyancheng
创建时间:2015-08-27
最后更新时间:2026-12-21

功能：原生 PHP Session 封装（按需启动、定时更新 Session ID）。
仅支持 FPM / CLI 等标准 PHP 运行时；原生 session 在请求结束时自动落盘。
*/
class sessionModel {
	public $time_session_id = 120;//session id更新时间间隔

	public function start($sessid_init = false, $path = '/') {
		$sessionName = isset(mPHP::$CFG['session_name']) ? mPHP::$CFG['session_name'] : 'PHPSESSID';
		$sessid = $sessid_init ?: (isset($_COOKIE[$sessionName]) ? $_COOKIE[$sessionName] : false);

		if( !isset($_SESSION) ) {
			if( session_status() === PHP_SESSION_NONE ) {
				// 与默认 php 序列化格式不同，统一为 php_serialize，避免解析歧义
				ini_set('session.serialize_handler', 'php_serialize');
				// 会话 Cookie 安全属性：禁止 JS 读取、仅走 Cookie、HTTPS 下仅加密传输、SameSite 防跨站
				$secure = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
					|| (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
					|| (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
				ini_set('session.use_strict_mode', '1');
				ini_set('session.use_only_cookies', '1');
				ini_set('session.use_trans_sid', '0');
				ini_set('session.cookie_httponly', '1');
				ini_set('session.cookie_secure', $secure ? '1' : '0');
				session_set_cookie_params(array(
					'lifetime' => 0,
					'path' => $path,
					'httponly' => true,
					'secure' => $secure,
					'samesite' => 'Lax',
				));
			}
			session_name($sessionName);
			if( is_string($sessid) && preg_match('/^[A-Za-z0-9,-]{22,128}$/', $sessid) ) session_id($sessid);
			session_start();
		}

		//定时更新 session id，增大劫持难度
		if( !isset($_SESSION['createtime']) ) {
			$_SESSION['createtime'] = time();
		} elseif( $_SESSION['createtime'] + $this->time_session_id <= time() ) {
			$_SESSION['createtime'] = time();
			if( session_status() === PHP_SESSION_ACTIVE && !headers_sent() ) session_regenerate_id(true);
		}
	}
}
