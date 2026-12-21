<?php
/*
作者:moyancheng
最后更新时间:2026-12-21
*/

/*
功能：url转换
?c=article&a=category&type=node&key=a&page=2
   article  -category     -node    -a     -2.html

?c=article&a=index&type=node&page=1
c=article
a=index
type=node
page=1

   article  -index     -node     -1.html

?c=article&a=view&id=1
   article  -view   -1.html
U('?c=article&a=view',array('id'=1,'page'=1));
U('?c=article&a=view&id=1&page=1');
article-view-1-1.html
article/view/1/1.html
*/
function U($strUrl = '',$true = true) {
	$arrGet = $arrVal =  $arrData =  array();
	$intDepth = 0;
	$intDepthMax = mPHP::$CFG['url_depth'];
	
	if( $strUrl === '' ) return $_GET['c'] == 'blog' ? BLOG_URL : INDEX_URL;
	
	$arrData = array(
		'?' => '',
		'index.php' => ''
	);
	$strUrl = strtr($strUrl,$arrData);
	
	//如果链接地址以http://开头就不用INDEX_URL
	if( substr($strUrl,0,7) == 'http://' ) {
        $leng = strpos($strUrl,'/',7);
        $url = substr($strUrl,0,$leng).'/';
        $strUrl = strtr($strUrl,array($url => ''));
    } else if( substr($strUrl,0,8) == 'https://' ) {
        $leng = strpos($strUrl,'/',8);
        $url = substr($strUrl,0,$leng).'/';
        $strUrl = strtr($strUrl,array($url => ''));
    } else {
        $url = INDEX_URL;
    }
	
	if(mPHP::$CFG['url_type'] == 'DIR') $flag = '/';
	elseif(mPHP::$CFG['url_type'] == 'NODIR') $flag = '-';
	else {
		if($strUrl[0] != '?') $strUrl = "{$url}?{$strUrl}";
		return $strUrl;
	}
	
	$arrData = explode('&',$strUrl);
	foreach( $arrData as $str) {
		$arrVal = explode('=',$str);
		$arrGet[$arrVal[0]] = $arrVal[1];
	}

	$strUrl = '';
	foreach($arrGet as $key => $val) {
		if( $intDepth < $intDepthMax ) {
			$strUrl .= "{$val}{$flag}";
			++$intDepth;
		} else {
			$strUrl .= "{$val}-";
		}
	}
	
	$strUrl =  $url.trim($strUrl,'/-');
	if($true)$strUrl .= mPHP::$CFG['url_suffix'];
	
	return $strUrl;
}

//调试，输出变量
function P($val,$true = true) {
	echo '<pre>';
	if( is_array($val) ) print_r($val);
	else var_dump($val);
	echo '</pre>';
	if($true) mPHP::_exit();
}

//返回唯一的 Service 实例
//同一个 Service 只实例化一次
function S($service) {
	$service = "{$service}Service";
	return container::get($service, function() use ($service) {
		return new $service;
	});
}

function D($dao) {
	$dao = "{$dao}Dao";
	return container::get($dao, function() use ($dao) {
		return new $dao;
	});
}

function M($model,$arrConfig = array() ) {
	$model = "{$model}Model";
	$key = $arrConfig ? $model . serialize($arrConfig) : $model;
	return container::get($key, function() use ($model,$arrConfig) {
		return $arrConfig ? new $model($arrConfig) : new $model();
	});
}

/**
 * 请求级容器：替代函数内 static 变量，便于常驻运行时 reset
 */
class container {
	public static $items = array();

	public static function get($key, $factory) {
		if( !array_key_exists($key, self::$items) ) self::$items[$key] = $factory();
		return self::$items[$key];
	}

	public static function reset() {
		self::$items = array();
	}
}

//精简html : 清除换行符,清除制表符,去掉注释标记
function mini_html($html) {
	$arrData = preg_split( '/(<pre.*?\/pre>)/ms', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$html = '';
	foreach ( $arrData as $str ) {
		if ( strpos( $str, '<pre' ) !== 0 ) {
			$str = preg_replace( '#/\*.+?\*/#s','', $str );//过滤脚本注释 /* */
			$str = preg_replace( '#(?<!:)(?<!\\\\)(?<!\')(?<!")//(?<!\')(?<!").*\n#','', $str );//过滤脚本注释 //
			$str = preg_replace( '#<!--[^\[<>].*[^\]!]-->#sU', '', $str );//移除html注释 <!-- --> 
			$str = preg_replace( '#[\n\r\t]+#', ' ', $str );//空格替换回车或tab
			$str = preg_replace( '#>\s*<#', '><', $str );//移除标签间的空白
			$str = preg_replace( '#\s{2,}#', ' ', $str );//多个空格合并为一个空格
		}
		$html .= $str;
	}
	return $html;
}

function mlog($log = '',$file = '') {
	if( $file == '' ) $file = LOG_PATH.'log.txt';
	$log = print_r($log,true);
	$request_id = class_exists('mPHP', false) ? mPHP::requestId() : '';
	$prefix = "date：" . date("Y-m-d H:i:s");
	if( $request_id !== '' ) $prefix .= "\nrequest_id：{$request_id}";
	$log = "{$prefix}\n{$log}\n";
	file_put_contents($file,$log,FILE_APPEND|LOCK_EX);
}
