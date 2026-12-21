<?php
/*
作者:moyancheng
创建时间:2012-03-01
最后更新时间:2015-07-05
*/

global $CFG;
$CFG['start_time']	= microtime(1);//开始运行时间
$CFG['db']['count']	= 				//数据库操作总数
	$CFG['db']['select']['totle'] =	//数据库查找总数
	$CFG['db']['select']['error'] =	//数据库查找出错f总数
	$CFG['db']['insert']['totle'] =	//数据库插入总数
	$CFG['db']['insert']['error'] =	//数据库插入出错总数
	$CFG['db']['update']['totle'] =	//数据库更新总数
	$CFG['db']['update']['error'] =	//数据库更新出错总数
	$CFG['db']['delete']['totle'] =	//数据库删除总数
	$CFG['db']['delete']['error'] = 0;	//数据库删除出错总数
isset( $CFG['template']['tag_left'] ) or $CFG['template']['tag_left'] = '<!--#';		/* 模版标签，编译后替换为：<?php */
isset( $CFG['template']['tag_right'] ) or $CFG['template']['tag_right'] = '#-->';	/* 模版标签，编译后替换为：?> 	*/

//定义关键文件夹的绝对路径,提高include文件效率
defined('LIBS_PATH') or define('LIBS_PATH',							INDEX_PATH.'libs/');		//库目录
defined('MPHP_PATH') or define('MPHP_PATH',						__DIR__.'/');	//框架根目录
defined('CACHE_PATH') or define('CACHE_PATH',						LIBS_PATH.'cache/');				//缓存目录
defined('CACHE_HTML_PATH') or define('CACHE_HTML_PATH',		CACHE_PATH.'html/');				//html缓存目录
defined('TPL_C_PATH') or define('TPL_C_PATH',							CACHE_PATH.'tpl_c/');				//模版编译目录
defined('CONTROLLERS_ADMIN') or define('CONTROLLERS_ADMIN',	INDEX_PATH.'admin/libs/controllers/');	//控制器目录

defined('CONTROLLERS_PATH') or define('CONTROLLERS_PATH',		LIBS_PATH.'controllers/');	//控制器目录
defined('MODELS_PATH') or define('MODELS_PATH',					LIBS_PATH.'models/');		//model目录
defined('DAOS_PATH') or define('DAOS_PATH',						LIBS_PATH.'daos/');			//dao目录
defined('SERVICES_PATH') or define('SERVICES_PATH',					LIBS_PATH.'services/');		//services目录
defined('TPL_PATH') or define('TPL_PATH',								LIBS_PATH.'tpl/');			//模版目录
defined('LOG_PATH') or define('LOG_PATH',								LIBS_PATH.'logs/');			//日志目录

defined('STATIC_PATH') or define('STATIC_PATH',						WEB_PATH.'static/');				//静态目录
defined('TPL_MPHP_PATH') or define('TPL_MPHP_PATH',				MPHP_PATH.'tpl/');					//mPHP模版目录

if( !defined('STATIC_URL') && isset($_SERVER['SERVER_NAME']) ) {
    $dir = isset( $_SERVER['SCRIPT_NAME'] ) ? dirname($_SERVER['SCRIPT_NAME']) : '';
    if( empty($dir) ) {
        $dir = isset( $_SERVER['REQUEST_URI'] ) ? dirname($_SERVER['REQUEST_URI']) : '';
    }
    if( empty($dir) ) {
        $dir = isset( $_SERVER['DOCUMENT_URI'] ) ? dirname($_SERVER['DOCUMENT_URI']) : '';
    }
	define('STATIC_URL',		"//{$_SERVER['SERVER_NAME']}{$dir}/static/");//静态目录 URL
	defined('JS_URL') or define('JS_URL',				STATIC_URL.'js/');	//js脚本 URL
	defined('CSS_URL') or define('CSS_URL',			STATIC_URL.'css/');	//样式 URL
	defined('IMAGES_URL') or define('IMAGES_URL',	STATIC_URL.'images/');//图片 URL
}

defined('MODELS_MPHP') or define('MODELS_MPHP'			,MPHP_PATH.'models/');

//核心类
class mPHP {
	public static $mPHP = false;
	public static $CFG = false;
	public static $debug = false;
	public static $view = false;
	public static $response = false;
	public static $errorRenderer = null;
	public static $exit = false;
	public static $is_mobile = false;
	public static $db = false;
	public static $pool = false;
	public static $include_file_lists = array();
	public static $log_buffers = array();
	public static $log_buffer_size = 0;
	public static $log_shutdown_registered = false;
	public static $log_writing = false;
	public static $request_id = false;
	
	private function __construct() {
        require_once MPHP_PATH.'inc/exceptions.php';
        self::inc(MPHP_PATH.'inc/functions.php');
        self::inc(MPHP_PATH.'inc/response.php');
        if(!self::$response) self::$response = new Response();
        mError::register();
		if(!self::$view) self::$view = new view();
		if(!self::$CFG) self::$CFG = $GLOBALS['CFG'];
		if(!self::$debug) self::$debug = isset(self::$CFG['debug']) ? (bool)self::$CFG['debug'] : false;
		self::inc(MPHP_PATH.'inc/sqlProfiler.php');
		sqlProfiler::boot(self::$CFG);
		spl_autoload_register([__CLASS__,'autoLoader']);
	}
	
	public function run() {
		safe::safeGPC();
		router::run();
		$c = isset($_GET['c']) && is_string($_GET['c']) ? $_GET['c'] : '';
		$a = isset($_GET['a']) && is_string($_GET['a']) ? $_GET['a'] : '';
		// c/a 仅允许合法标识符，避免路径穿越或拼接出意外的类/方法名
		if( $c !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $c) ) {
			throw new NotFoundException('控制器不存在');
		}
		if( $a !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $a) ) {
			throw new NotFoundException('Action 不存在');
		}
		$controller	= $c !== '' ? "{$c}Controller" : 'indexController';
		$action		= $a !== '' ? "{$a}Action"  : 'indexAction';

		if( method_exists($controller,$action) ) {
			$controller = new $controller;
			call_user_func(array($controller,$action));
		} else {
			throw new NotFoundException("Action 不存在：{$controller}::{$action}");
		}
	}

	/*
	功能：$obj = new newClass();	//自动加载特定的php文件，省去繁琐的include
	*/
	public static function autoLoader($className) {
		if( !is_string($className) || !preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $className) ) {
			throw new HttpException(500, '非法的类名');
		}
		$file = strtr($className,array('\\' => '/')) . '.php';

		if( substr($file,-14) == 'Controller.php' ) {
			if( is_file(CONTROLLERS_PATH.$file) ) {
				include CONTROLLERS_PATH.$file;
			} else {
				throw new NotFoundException("控制器不存在：{$file}");
			}
		} elseif(substr($file,-11) == 'Service.php') {
			if( is_file(SERVICES_PATH.$file) ) {
				include SERVICES_PATH.$file;
			} else {
				throw new HttpException(500, "service 模块不存在：{$file}");
			}
		} elseif(substr($file,-7) == 'Dao.php') {
			if( is_file(DAOS_PATH.$file) ) {
				include DAOS_PATH.$file;
			} else {
				throw new HttpException(500, "dao 模块不存在：{$file}");
			}
		} elseif( substr($file,-9) == 'Model.php' ) {
			if( is_file(MODELS_MPHP.$file) ) {
				include MODELS_MPHP.$file;
			} elseif( is_file(MODELS_PATH.$file) ) {
				include MODELS_PATH.$file;
			} else {
				throw new HttpException(500, "model 模块不存在：{$file}");
			}
		} elseif( is_file(INDEX_PATH.'libs/exts/class/'.$file) ) {
			include INDEX_PATH.'libs/exts/class/'.$file;//加载外部引用类
		} else {
            self::error('访问错误！', "未定义操作 $file");
			return false;
		}
	}

	public static function error($title = '',$msg = '') {
		$logData = array(
			'time' => date('c'),
			'level' => 'ERROR',
			'error_type' => 'FRAMEWORK_ERROR',
			'message' => $title . ' ' . $msg,
			'context' => self::logContext(),
		);
		self::log('ERROR', "{$title}: {$msg}", $logData);
		self::flushLogs();

		throw new HttpException(503, $title . ($msg !== '' ? ' ' . $msg : ''));
	}

	/**
	 * 注册应用层错误页渲染器：function($e) { ...; return true; }
	 * 返回 false 或未注册时，框架输出内置降级页面
	 */
	public static function setErrorRenderer($renderer) {
		self::$errorRenderer = $renderer;
	}

	/**
	 * 把 HTTP 异常渲染成页面（由入口统一调用）
	 */
	public static function renderHttpException($e) {
		self::status($e->status);
		if( !empty($e->headers) ) {
			foreach($e->headers as $key => $value) self::header($key, $value);
		}

		if( self::$errorRenderer ) {
			try {
				$handled = call_user_func(self::$errorRenderer, $e);
				if( $handled !== false ) return;
			} catch( Throwable $ex ) {
				// 渲染器自身异常时降级为内置页面，避免错误页递归失败
			}
		}

		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . (int)$e->status . '</title></head>';
		echo '<body><h1>' . (int)$e->status . '</h1><p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p></body></html>';
	}

	/**
	 * 未捕获异常：记日志 + 500
	 */
	public static function handleThrowable($e) {
		$logData = array(
			'time' => date('c'),
			'level' => 'ERROR',
			'error_type' => get_class($e),
			'message' => $e->getMessage(),
			'file' => $e->getFile(),
			'line' => $e->getLine(),
			'context' => self::logContext(),
		);
		self::log('ERROR', get_class($e) . ': ' . $e->getMessage(), $logData);
		self::flushLogs();

		self::status(500);
		if( self::$debug ) {
			echo '<pre style="padding:20px;font:13px/1.6 monospace;white-space:pre-wrap">';
			echo htmlspecialchars(get_class($e) . ': ' . $e->getMessage(), ENT_QUOTES, 'UTF-8'), "\n\n";
			echo htmlspecialchars($e->getFile() . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8'), "\n\n";
			echo htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8');
			echo '</pre>';
		} else {
			echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>500</title></head><body><h1>500</h1></body></html>';
		}
	}

	//同一个文件，只加载一次
	public static function inc($filename) {
		isset(self::$include_file_lists[$filename]) or ( (self::$include_file_lists[$filename] = true) and include $filename);  
	}

	/*
	逻辑上结束当前请求：抛 StopException，由入口统一收尾响应
	*/
	public static function _exit($true = 0) {
		self::$exit = true;
		throw new StopException();
	}

	/*
	 * 响应头写入 Response 对象，不再直接调用 header()
	 */
	public static function header($key,$value) {
		if( self::$response ) self::$response->setHeader($key,$value);
	}

	public static function setcookie($name,$value,$expire=0,$path='/',$domain='',$secure=false,$httponly=false) {
		if( self::$response ) self::$response->setCookie($name,$value,$expire,$path,$domain,$secure,$httponly);
	}

	/*
	 * 跳转：抛异常由入口统一处理，兼容常驻运行时
	 */
	public static function redirect($url,$status=302) {
		throw new RedirectException($url,$status);
	}

	public static function status($http_status_code) {
		if( self::$response ) self::$response->setStatus($http_status_code);
	}

	public static function init() {
		if( !self::$mPHP ) self::$mPHP = new mPHP();
		return self::$mPHP;
	}

	/*
	 * 请求级重置：测试或常驻运行时在两次请求之间调用
	 */
	public static function reset() {
		self::$view = new view();
		self::$response = new Response();
		self::$is_mobile = false;
		self::$request_id = false;
		self::$exit = false;
		router::$path_info = '';
		if( class_exists('container', false) ) container::reset();
		if( class_exists('sqlProfiler', false) ) sqlProfiler::reset();
	}
	
	public static function initSite() {
		initModel::initMainDir();
		initModel::initDb();
	}

	public static function requestId() {
		if( self::$request_id !== false ) return self::$request_id;

		$rid = '';
		if( !empty($_SERVER['HTTP_X_REQUEST_ID']) ) {
			$rid = (string)$_SERVER['HTTP_X_REQUEST_ID'];
		} elseif( !empty($_SERVER['UNIQUE_ID']) ) {
			$rid = (string)$_SERVER['UNIQUE_ID'];
		}
		if( $rid !== '' ) {
			$rid = preg_replace('/[^a-zA-Z0-9_\-:.]/', '', $rid);
			$rid = substr($rid, 0, 64);
		}
		if( $rid === '' ) {
			$rid = bin2hex(random_bytes(8));
		}
		self::$request_id = $rid;
		return self::$request_id;
	}

	public static function logContext() {
		return array(
			'request_id' => self::requestId(),
			'method' => isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '',
			'uri' => isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
			'ip' => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '',
			'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
			'pid' => function_exists('getmypid') ? getmypid() : 0,
		);
	}

    public static function log($level, $message, $context = array()) {
		if( !defined('LOG_PATH') ) return false;
		$level = strtoupper(trim((string)$level));
		if( $level == 'WARN' ) $level = 'WARNING';
		if( !isset(mError::$_levels[$level]) ) $level = 'INFO';

		if( is_array($message) || is_object($message) ) {
			$message = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		}
		$message = trim(strtr((string)$message, array("\r\n" => "\n", "\r" => "\n")), "\n");
		if( $message === '' ) return true;
		if( !is_array($context) ) $context = array('extra' => $context);

		if( !self::$log_shutdown_registered ) {
			self::$log_shutdown_registered = true;
			register_shutdown_function([__CLASS__, 'flushLogs']);
		}
		if( !is_dir(LOG_PATH) ) @mkdir(LOG_PATH,0755,true);

		$date = date('Y-m-d');
		$filepath = LOG_PATH ."{$level}-{$date}.log";
		$request_id = self::requestId();
		$line = date('Y-m-d H:i:s') . " [{$level}] [rid={$request_id}] {$message}";
		if( !empty($context) ) {
			$line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		}
		$line .= "\n";
		if( !isset(self::$log_buffers[$filepath]) ) self::$log_buffers[$filepath] = '';
		self::$log_buffers[$filepath] .= $line;
		self::$log_buffer_size += strlen($line);

		$max = isset(self::$CFG['log_buffer_size']) ? (int)self::$CFG['log_buffer_size'] : 65536;
		if( $max < 1024 ) $max = 1024;
		if( self::$log_buffer_size >= $max || $level == 'ERROR' || $level == 'CRITICAL' ) {
			self::flushLogs();
		}
		return true;
    }

	public static function flushLogs() {
		if( self::$log_writing ) return false;
		if( empty(self::$log_buffers) ) return true;

		self::$log_writing = true;
		if( !is_dir(LOG_PATH) ) @mkdir(LOG_PATH,0755,true);
		foreach(self::$log_buffers as $filepath => $content) {
			if( $content === '' ) continue;
			@file_put_contents($filepath,$content,FILE_APPEND | LOCK_EX);
		}
		self::$log_buffers = array();
		self::$log_buffer_size = 0;
		self::$log_writing = false;
		return true;
	}
	
}

//简单路由
class router {
	public static $controller = 'index';
	public static $action = 'index';
	public static $path_info = '';

	public static function run() {
		// 解析 URL 到 $_GET；路由表已废弃，nginx 负责静态文件，控制器负责路由
		self::path_info();
		return false;
	}

	public static function path_info() {
		$path_info = '';
		if( !empty( $_SERVER['PATH_INFO'] ) ) {
			$path_info = $_SERVER['PATH_INFO'];
		} else if( !empty( $_SERVER['REQUEST_URI'] ) ) {
			$path_info = $_SERVER['REQUEST_URI'];
		} else if( !empty( $_SERVER['QUERY_STRING'] ) ) {
			$path_info = $_SERVER['QUERY_STRING'];
		} else if( !empty( $_SERVER['argv'][1] ) ) {
			$path_info = $_SERVER['argv'][1];
		}

		if( empty($path_info) ) return -1;

		$path_info = preg_replace('#^/\w+\.php#', '/', $path_info);
		$path_only = $path_info;
		if( strpos($path_only, '?') !== false ) {
			$path_only = parse_url($path_only, PHP_URL_PATH);
			if( $path_only === null ) $path_only = $path_info;
		}
		self::$path_info = $path_only;
		mPHP::$is_mobile = mobileModel::is_mobile();

		// 使用 /?c=index&a=index 方式访问
		$query = '';
		if( strpos($path_info, '?') !== false ) {
			$query = parse_url($path_info, PHP_URL_QUERY);
		} elseif( strpos($path_info, '=') !== false ) {
			$query = $path_info;
		}
		if( $query !== null && $query !== '' ) {
			parse_str($query,$_get);
			// 只有 query 里真的带了 c / a 才走「查询串路由」，
			// 否则 /search?wd=php 会被入口处的默认 c=blog 抢先短路
			if( !empty($_get['c']) || !empty($_get['a']) ) {
				if( !empty($_get['c']) ) $_GET['c'] = $_get['c'];
				if( !empty($_get['a']) ) $_GET['a'] = $_get['a'];
				unset($_get);
				return 1;
			}
			unset($_get);
		}
		$path_info = $path_only;
		// ------------------------

		//使用路由规则解析URL
		//是否开启了路由
		if( !empty(mPHP::$CFG['router']) ) {
			$slash_pos = strpos($path_info,'/',1);
			$first_param = $slash_pos === false ? ltrim($path_info,'/') : substr($path_info,1,$slash_pos - 1); //获取url上的第一个参数，用于对象router中的路由规则；
			$config = mPHP::$CFG['router'];

			if( isset($config[$first_param])) {
				foreach ($config[$first_param] as $v) {
					$count = 0; //记录成功替换的个数
					$path_info = preg_replace($v[0],$v[1],$path_info,-1,$count);
					if($count > 0) break; //只要匹配上一个，则停止匹配，故在$CFG['router']从上到下有优先权。
				}
			}
		}
		$url_suffix = !empty(mPHP::$CFG['url_suffix']) ? mPHP::$CFG['url_suffix'] : false;
		if( $url_suffix && $url_suffix != '/' && ($url_suffix_pos = strrpos($path_info, $url_suffix) ) ) $path_info = substr($path_info, 0, $url_suffix_pos);
		if( isset(mPHP::$CFG['url_type']) && mPHP::$CFG['url_type'] == 'NODIR') $path_info = str_replace('-', '/', $path_info); // 无目录的user-info-15.html

		if( self::$path_info != $path_info ) {
			$mark = ',';
			$path_info = preg_replace('#^/\w+\.php#', $mark, $path_info);
			if($path_info == '/') $path_info = $mark;

			$splits = explode($mark, trim($path_info, $mark));

			// 路由解析结果优先于入口处的默认值（否则 /view/1/ 会被默认的 c=blog 覆盖）
			$_GET['c'] = empty($splits[0]) ? (empty($_GET['c']) ? self::$controller : $_GET['c']) : $splits[0];
			$_GET['a'] = empty($splits[1]) ? (empty($_GET['a']) ? self::$action  : $_GET['a']) : $splits[1];

			$count = count($splits);
			for($i = 2; $i < $count; $i += 2) {
				if( isset($splits[$i]) && isset($splits[$i+1])) $_GET[$splits[$i]] = $splits[$i+1];
			}
			return 2;
		}
		// ------------------------

		/*
		直接解析url
		http://xxx/q/w/e/r/t/y 解析为
		$_GET['c'] = q
		$_GET['a'] = w
		$_GET['e'] = r
		$_GET['t'] = y
		*/
		$path_info = trim(self::$path_info,'/');
		$_get = explode('/', $path_info);
		if( !empty($_get[0]) ) $_GET['c'] = $_get[0];
		if( !empty($_get[1]) ) $_GET['a'] = $_get[1];
		$count = count($_get);
		for($i = 2; $i < $count; $i += 2) {
			if( !empty($_get[$i]) && isset($_get[$i+1]) && $_get[$i] != 'c' && $_get[$i] != 'a' ) $_GET[$_get[$i]] = $_get[$i+1];
		}
		if( !empty($_GET['c']) || !empty($_GET['a']) ) return 3;

		return 4;
	}
}


//控制器
class controller {
	public static $view = false;
	
	public function __construct() {
		if(!self::$view) self::$view = mPHP::$view;
	}
}

//为控制器提供逻辑处理服务
class service {}

//为逻辑处理服务提供数据库操作
class dao {
	public static $db = 0;
	public static $table_prefix = 0;
	
	public function __construct() {
		if(!self::$db) self::$db = db::init();
		if(!self::$table_prefix) self::$table_prefix = mPHP::$CFG['table_prefix'];
	}

	public function __destruct() {
		if(mPHP::$pool) mPHP::$pool->free();
		self::$db = false;
	}
}

class db {
	public static $db = [];

	public static function init($name = 'master') {
		if( empty(self::$db[$name]) ) {
			if( !mPHP::$pool ) mPHP::$pool = M('pool');
			self::$db[$name] = mPHP::$pool->get();
		}
		return self::$db[$name];
	}
}

/*
视图类
一:加载模版文件 

二:编译模版文件
	处理Inlcude
	替换<!--#标签为<?php
*/
class view {
	public $includeCount = 0;
	public $includeMs = 0.0;
	public $is_mini_html = false;

    public $data = [];

	//加载xxx.tpl.html模版文件，渲染结果直接输出到当前输出缓冲
	public function loadTpl($tpl) {
		ob_start();
		$this->_include($tpl);
		$html = (string)ob_get_clean();

		// HTML 压缩只针对静态发布产物，由 staticPagePublisher 落盘前执行，动态响应保持原样
		if( $this->is_mini_html && mPHP::$response ) mPHP::$response->minify = true;

		if( class_exists('sqlProfiler', false) && sqlProfiler::enabled() ) {
			sqlProfiler::emitHeaders();
			$html .= sqlProfiler::debugHtml();
		}
		echo $html;
	}
	
	//编译模版
	public function tplCompile($str) {
		//处理include标签
		$str = preg_replace( "/<!--#\s*layout\s*:\s*([^ ]+);*\s*#-->/", '<?php $this->_include(\'\\1\') ?>', $str );
		/*替换<!--# #-->标签为<?php ?>*/
		$str = strtr($str,array(mPHP::$CFG['template']['tag_left'] => '<?php ', mPHP::$CFG['template']['tag_right'] => ' ?>'));
		return $str;
	}
	
	/*
	渲染模版并输出到当前缓冲：源模板变更时自动重编译，
	编译产物与源模板 mtime 同步，避免每次请求重复编译
	*/
	public function _include($tpl) {
		$__t0 = microtime(true);
		if( !is_string($tpl) || !preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', $tpl) ) {
			mPHP::log('WARNING', "非法的模版名：{$tpl}");
			echo '模版文件不存在：' . htmlspecialchars((string)$tpl, ENT_QUOTES, 'UTF-8');
			return;
		}
		$tpl_file = TPL_PATH."{$tpl}.tpl.html";
		if( !is_file($tpl_file) ) $tpl_file = TPL_MPHP_PATH."{$tpl}.tpl.html";
		if( !is_file($tpl_file) ) {
			mPHP::log('WARNING', "模版文件不存在：{$tpl}");
			echo '模版文件不存在：' . htmlspecialchars($tpl, ENT_QUOTES, 'UTF-8');
			return;
		}

		$tpl_c_file = TPL_C_PATH . "{$tpl}.tpl.php";
		if( !is_file($tpl_c_file) || filemtime($tpl_file) !== filemtime($tpl_c_file) ) {
			$this->compileTpl($tpl_file, $tpl_c_file);
		}

		extract($this->data, EXTR_SKIP);
		include $tpl_c_file;

		$this->includeCount++;
		$this->includeMs += (microtime(true) - $__t0) * 1000;
	}

	//编译模版：先写临时文件再 rename，避免并发读到写了一半的编译产物
	private function compileTpl($tpl_file, $tpl_c_file) {
		$html = '<?php if(!defined("INIT_MPHP"))return;?>' . $this->tplCompile((string)file_get_contents($tpl_file));
		$dir = dirname($tpl_c_file);
		if( !is_dir($dir) ) @mkdir($dir, 0755, true);
		$tmp = $tpl_c_file . '.' . getmypid() . '.tmp';
		if( @file_put_contents($tmp, $html) !== false ) {
			@touch($tmp, filemtime($tpl_file));
			if( @rename($tmp, $tpl_c_file) ) {
				if( function_exists('opcache_invalidate') ) @opcache_invalidate($tpl_c_file, true);
				return;
			}
			@unlink($tmp);
		}
		@file_put_contents($tpl_c_file, $html);
		@touch($tpl_c_file, filemtime($tpl_file));
		if( function_exists('opcache_invalidate') ) @opcache_invalidate($tpl_c_file, true);
	}
}

class safe {
	
	//简单的过滤，防止get post cookie注入
	public static function safeGPC() {
		self::filter($_GET);
		self::filter($_POST);
		self::filter($_COOKIE);
	}
	
	public static function filter(&$value) {
		if( is_array($value) ) {
			foreach( $value as &$row) self::filter($row);
		} else {
			$value = trim($value);
			$value = str_replace("\0", '', $value);
			$mode = isset(mPHP::$CFG['input_escape']) ? mPHP::$CFG['input_escape'] : '';
			if( $mode === 'legacy' ) {
				$value = addslashes(htmlspecialchars($value, ENT_QUOTES));
			} elseif( $mode === 'html' ) {
				$value = htmlspecialchars($value, ENT_QUOTES);
			}
		}
	}
	
	//还原字符串
	public static function restore($str) {
		return htmlspecialchars_decode(stripslashes($str));
	}
	
	//随机生成验证码
	public static function getKey() {
		$strKey = '';
		$string = 'abcdefghijkmnpqrstuvwxyz2356789';
		$max = strlen($string) - 1;
		$i = 5;
		while($i) {
			$strKey .= $string[random_int(0, $max)];
			--$i;
		}
		return $strKey;
	}
	
	//生成令牌
	public static function getToken() {
		return md5(random_bytes(32));
	}

	//常量时间比较令牌：任一方为空或非字符串均视为不匹配
	public static function equal($expected, $actual) {
		return is_string($expected) && is_string($actual) && $expected !== '' && hash_equals($expected, $actual);
	}
	
	//检测跳转域名是否正确
	public static function checkDomain() {}
	
}

class mError {
    public static $_levels = array(
		'CRITICAL' => '1',
		'ERROR' => '2',
		'WARNING' => '3',
		'NOTICE' => '4',
		'INFO' => '5',
		'DEBUG' => '6',
		'ALL' => '7'
	);
	private static $registered = false;
	private static $handling = false;
	private static $rendering = false;
	private static $reservedMemory;

    public static function register() {
		if( self::$registered ) return;
		self::$registered = true;
		self::$reservedMemory = str_repeat(' ', 1024 * 512); // preallocate 512KB
        set_error_handler([__CLASS__, 'errorHandler'], E_ALL);
        set_exception_handler([__CLASS__, 'exceptionHandler']);
        register_shutdown_function([__CLASS__, 'shutdownHandler']);
    }

    public static function errorHandler($errcode, $errmsg, $errfile, $errline) {
		if( (error_reporting() & $errcode) === 0 ) return true;
        self::handler($errcode, $errmsg, $errfile, $errline);
		return true;
    }

    public static function exceptionHandler($exception) {
		$message = $exception instanceof \Throwable ? $exception->getMessage() : (string)$exception;
		$trace = $exception instanceof \Throwable ? $exception->getTraceAsString() : '';
		$file = $exception instanceof \Throwable ? $exception->getFile() : __FILE__;
		$line = $exception instanceof \Throwable ? $exception->getLine() : __LINE__;
        self::handler(E_ERROR, $message, $file, $line, $trace, true);
		mPHP::flushLogs();
		self::renderFatal('Uncaught Exception', $message, $file, $line);
    }

    public static function shutdownHandler() {
		self::$reservedMemory = null; // Free memory so we have enough to process logging
		$e = error_get_last();
		if( is_array($e) && isset($e['type']) && self::isFatalErrorType($e['type']) ) {
			self::handler($e['type'], $e['message'], $e['file'], $e['line'], '', true);
			self::renderFatal('Fatal Error', $e['message'], $e['file'], $e['line']);
		}
		mPHP::flushLogs();
    }

	private static function esc($value) {
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	private static function renderFatal($title, $errmsg, $errfile, $errline) {
		if( self::$rendering ) return;
		self::$rendering = true;
		mPHP::status(500);
		mPHP::flushLogs();
		// 致命错误发生在 shutdown / error handler 里，此路径必须直接 exit，不能再抛异常
		if( mPHP::$debug ) {
			$msg = self::esc($errmsg) . '<br>' . self::esc($errfile . ':' . $errline) . '<br>request_id=' . self::esc(mPHP::requestId());
			try {
				if( class_exists('view', false) && mPHP::$view ) {
					mPHP::$view->data['title'] = $title;
					mPHP::$view->data['msg']   = $msg;
					mPHP::$view->loadTpl('error');
				} else {
					echo self::esc("{$title}: {$errmsg} in {$errfile}:{$errline} request_id=" . mPHP::requestId());
				}
			} catch (Throwable $e) {
				echo self::esc("{$title}: {$errmsg} in {$errfile}:{$errline}");
			}
		}
		exit;
	}

	private static function errorName($errcode) {
		$map = array(
			E_ERROR => 'E_ERROR',
			E_WARNING => 'E_WARNING',
			E_PARSE => 'E_PARSE',
			E_NOTICE => 'E_NOTICE',
			E_CORE_ERROR => 'E_CORE_ERROR',
			E_CORE_WARNING => 'E_CORE_WARNING',
			E_COMPILE_ERROR => 'E_COMPILE_ERROR',
			E_COMPILE_WARNING => 'E_COMPILE_WARNING',
			E_USER_ERROR => 'E_USER_ERROR',
			E_USER_WARNING => 'E_USER_WARNING',
			E_USER_NOTICE => 'E_USER_NOTICE',
			E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
			E_DEPRECATED => 'E_DEPRECATED',
			E_USER_DEPRECATED => 'E_USER_DEPRECATED',
		);
		return isset($map[$errcode]) ? $map[$errcode] : 'E_UNKNOWN';
	}

	private static function level($errcode) {
		$critical = array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR);
		$warning = array(E_WARNING,E_CORE_WARNING,E_COMPILE_WARNING,E_USER_WARNING,E_RECOVERABLE_ERROR);
		$notice = array(E_NOTICE,E_USER_NOTICE,E_DEPRECATED,E_USER_DEPRECATED);
		if( in_array($errcode,$critical,true) ) return 'CRITICAL';
		if( in_array($errcode,$warning,true) ) return 'WARNING';
		if( in_array($errcode,$notice,true) ) return 'NOTICE';
		return 'ERROR';
	}

	private static function requestContext() {
		return mPHP::logContext();
	}

	private static function isFatalErrorType($errcode) {
		$fatal = array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR);
		return in_array($errcode, $fatal, true);
	}

    public static function handler($errcode, $errmsg, $errfile, $errline, $trace = '', $force_fatal = false) {
        if( self::$handling ) return;
		self::$handling = true;

		$level = self::level($errcode);
			$logData = array(
				'time' => date('c'),
				'level' => $level,
				'error_type' => self::errorName($errcode),
			'code' => $errcode,
			'message' => (string)$errmsg,
			'file' => (string)$errfile,
			'line' => (int)$errline,
			'context' => self::requestContext(),
			);
			if( $trace !== '' ) $logData['trace'] = $trace;

			mPHP::log($level, (string)$errmsg, $logData);
			self::$handling = false;

		$is_fatal = $force_fatal || self::isFatalErrorType($errcode);
		if( $is_fatal ) {
			mPHP::flushLogs();
			self::renderFatal('PHP Error', (string)$errmsg, (string)$errfile, (int)$errline);
		}
    }

}
