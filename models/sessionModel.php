<?php
/*
作者:moyancheng
创建时间:2015-08-27
最后更新时间:2016-05-24

功能：因为swoole运行机制，导致原生PHP SESSION用法失效，所以写了一个简单通用的session管理模块
使用方式
$session = new sessionModel();
$session->start();

swoole拓展需要手动调用 $session->save() 保存修改后的session
单纯使用mPHP框架，SESSION操作与原生PHP一致
暂时不支持原生PHP调用swoole的SESSION，反之亦然
-------------------
PHP版本>=5.532，可以正常使用原生PHP操作session

*/
ini_set('session.serialize_handler', 'php_serialize');//PHP >= 5.5.32
class sessionModel {
	public $sid;
	public $save_path;
	public $cookie_lifetime = 86400;
	public $time_session_id = 120;//session id更新时间间隔
	public $prefix = 'sess_';
	public $renamed_sessionid = false;//是否启用定时更新sessionid，默认禁用

	public $session = [];

	public $cache;//存储方式，默认为文件存储

	public function __construct($cache = null) {
		$this->cache = $cache;
		$this->save_path = session_save_path();
		$this->save_path = empty($this->save_path) ? '/var/lib/php/session' : $this->save_path;
	}

	public function setRenamedSessionid($status = false) {
		$this->renamed_sessionid = $status;
	}

	public function start($sessid_init = false,$path = '/') {
		$sessionName = isset(mPHP::$CFG['session_name']) ? mPHP::$CFG['session_name'] :  'PHPSESSID';
		$allow_get = !empty(mPHP::$CFG['allow_get_session']);

		if( $allow_get && !empty($_GET[$sessionName]) ) {
			$sessid = $_GET[$sessionName];
		} elseif( isset( $_COOKIE[$sessionName] ) ) {
			$sessid = $_COOKIE[$sessionName];
		} else {
			$sessid = false;
		}
		$sessid = $sessid_init ? $sessid_init : $sessid;

		if( mPHP::$swoole ) {
			if( $sessid === false ) {
				$sessid = $this->generateSessionId();
			}
			$this->sid = $sessid;
			self::get();

			//定时更新sessionid，增大劫持难度
			if( !isset($_SESSION['createtime']) ) {
				$_SESSION['createtime'] = time();
			} elseif($_SESSION['createtime'] + $this->time_session_id <= time() ) {
				$file = $this->save_path . '/' . $this->prefix . $sessid;
				if( is_file($file) ) unlink($file);//删除旧SESSION缓存文件
				$_SESSION['createtime'] = time();
				if( $this->renamed_sessionid ) {
					$this->sid = $sessid = $this->generateSessionId();
				}
			}
			mPHP::$swoole['response']->cookie($sessionName,$sessid,time() +$this->cookie_lifetime,$path);//SESSION_ID存入cookie
		} else {
			if( !isset($_SESSION) ) {
				if( session_status() === PHP_SESSION_NONE ) {
					// 会话 Cookie 安全属性：禁止 JS 读取、仅走 Cookie、HTTPS 下仅加密传输、SameSite 防跨站
					$secure = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
						|| (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
						|| (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
					ini_set('session.use_strict_mode', '1');
					ini_set('session.use_only_cookies', '1');
					ini_set('session.use_trans_sid', '0');
					ini_set('session.cookie_httponly', '1');
					ini_set('session.cookie_secure', $secure ? '1' : '0');
					if( PHP_VERSION_ID >= 70300 ) {
						session_set_cookie_params(array(
							'lifetime' => 0,
							'path' => $path,
							'httponly' => true,
							'secure' => $secure,
							'samesite' => 'Lax',
						));
					} else {
						session_set_cookie_params(0, $path, '', $secure, true);
					}
				}
                session_name($sessionName);
                if( is_string($sessid) && preg_match('/^[A-Za-z0-9,-]{22,128}$/', $sessid) ) session_id($sessid);
                session_start();
            } 

			//定时更新sessionid，增大劫持难度
			if( !isset($_SESSION['createtime']) ) {
				$_SESSION['createtime'] = time();
			} elseif($_SESSION['createtime'] + $this->time_session_id <= time() ) {
				$_SESSION['createtime'] = time();
				if( session_status() === PHP_SESSION_ACTIVE && !headers_sent() ) session_regenerate_id(true);
			}
		}
	}

	private function generateSessionId() {
		if( function_exists('random_bytes') ) {
			return bin2hex(random_bytes(16));
		}
		return md5($_SERVER['REMOTE_ADDR'].microtime(1).rand(111111,999999));
	}

	//获取SESSION
	public function get() {
		 $data = 'a:0:{}';
		if( $this->cache ) {
			$key = $this->prefix . $this->sid;
			$raw = $this->cache->get($key);
			// 未命中时 get() 返回 false，不能直接 unserialize
			if( $raw !== false && $raw !== null && $raw !== '' ) $data = $raw;
		} else {
			$file = $this->save_path . '/' . $this->prefix . $this->sid;
			if( file_exists($file) ) {
				$mktime = filemtime($file);//session文件最后修改时间
				if(  $mktime + $this->cookie_lifetime >= time() ) {//判断session是否过期
					$data = file_get_contents($file);
				}
			}
		}
		$arrSession = @unserialize($data);
		$this->session = $_SESSION = is_array($arrSession) ? $arrSession : array();
	}

	//保存SESSION
	public function save($timeout = 0) {
		if( $this->cache ) {
			// 原生 SESSION 分支下 sid 为空，此时数据由 PHP 自己落盘，不重复写缓存
			if( empty($_SESSION) || empty($this->sid) ) return 0;
			$key = $this->prefix . $this->sid;
			// 第三个参数是「存活秒数」，不是绝对时间戳
			return $this->cache->set($key,serialize($_SESSION),(int)$timeout);
		} else {
			$time = time();
			$file = $this->save_path . '/' . $this->prefix . $this->sid;
			if( $_SESSION != $this->session ) {
				return file_put_contents($file, serialize($_SESSION), LOCK_EX);//$_SESSION 有变化则更新$_SESSION缓存文件
			}
		}
	}

	public function delete() {
		if( $this->cache ) {
			if( empty($this->sid) ) return;
			$key = $this->prefix . $this->sid;
			$this->cache->delete($key);
		} else {
			$file = $this->save_path . '/' . $this->prefix . $this->sid;
			if( file_exists($file) ) unlink($file);
		}
	}

	//获取/设置当前会话名称
	public function sessionName($sessionName = false) {
		if( $sessionName === false ) {
			if( mPHP::$swoole ) {
				$sessionName = isset(mPHP::$CFG['session_name']) ? mPHP::$CFG['session_name'] :  'MPHPSESSID';
			} else {
				$sessionName = isset(mPHP::$CFG['session_name']) ? mPHP::$CFG['session_name'] :  'PHPSESSID';
			}
		}
		$this->sessionName = $sessionName;
		return $sessionName;
	}

	public function __destruct() {
		if( mPHP::$swoole ) {
			$this->save($this->cookie_lifetime);
		}
	}
}
