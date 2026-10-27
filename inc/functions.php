<?php
/*
作者:moyancheng
最后更新时间:2013-05-17
最后更新时间:2015-07-02
*/

//显示某时刻运行详情
//使用示例:
//run_info(__FILE__,__LINE__,1);
function run_info($file = __FILE__,$line = __LINE__,$true = false) {
	echo "<div style='display:none'><br>程序运行至文件 $file ,第 $line 行共消耗",(microtime(1) - mPHP::$CFG['start_time']) * 1000,'ms；<br>';
	if($true) {
		$intSelectTotle = mPHP::$CFG['db']['select']['totle'];
		$intSelectError = mPHP::$CFG['db']['select']['error'];
		$intInsertTotle = mPHP::$CFG['db']['insert']['totle'];
		$intInsertError = mPHP::$CFG['db']['insert']['error'];
		$intUpdateTotle = mPHP::$CFG['db']['update']['totle'];
		$intUpdateError = mPHP::$CFG['db']['update']['error'];
		$intDeleteTotle = mPHP::$CFG['db']['delete']['totle'];
		$intDeleteError = mPHP::$CFG['db']['delete']['error'];
		$intTotle = $intSelectTotle + $intInsertTotle + $intUpdateTotle + $intDeleteTotle;
		echo '<br><table width="300px">',
				'<caption>数据库操作共',$intTotle,'次</caption>',
				'<tr><th>sql语句</th><th>操作总数</th><th>错误次数</th></tr>',
				'<tr><td align=center>select</td><td align=center>',$intSelectTotle,'</td><td align=center>',$intSelectError,'</td></tr>',
				'<tr><td align=center>insert</td><td align=center>',$intInsertTotle,'</td><td align=center>',$intInsertError,'</td></tr>',
				'<tr><td align=center>update</td><td align=center>',$intUpdateTotle,'</td><td align=center>',$intUpdateError,'</td></tr>',
				'<tr><td align=center>delete</td><td align=center>',$intDeleteTotle,'</td><td align=center>',$intDeleteError,'</td></tr>',
			'</table><pre>';
		print_r(get_included_files());
		echo '</pre>';
	}
	echo '</div>';
}

/*
功能：
	1.读取配置文件单个参数，或多个参数（数组）
	2.修改配置文件单个参数，或多个参数（数组）
$file：文件名
$key:读取/修改的键值，若为空则返回该配置文件所有参数
	1.$key可以当作二维数使用，使用方法$key = a.b ，函数会读取配置文件中的array[a][b]
$value:新参数/数组
*/
function C($path,$key = '',$value = '') {
	static $arrCfg = array();
	if( isset($arrCfg[$key]) ) {
	} else {
	}
	if( substr($path,-10) != 'config.php') $path = CONF_PATH. "$path.config.php";
	if(is_file($path)) {
		$arrConfig = include $path;
		//直接返回值
		if($value == '') {
			if($key == '') {							//返回该配置文件所有参数
				return $arrConfig;
			} elseif(array_key_exists($key,$arrConfig)) {	//返回对应键值的参数
				return $arrConfig["$key"];
			} elseif(strpos($key,'.')) {				//返回对应二维数组的参数
				$arrKey = explode('.',$key);
				if(isset($arrConfig[$arrKey[0]][$arrKey[1]])) {
					return $arrConfig[$arrKey[0]][$arrKey[1]];
				} else {
					return false;//echo "配置array[$arrKey[0]][$arrKey[1]]不存在<br><br>";
				}
			} else {
				return false;//配置文件' . $file . ' 键值'. $key.'不存在<br>';
			}
		} else {
		//更新参数与配置文件，并返回该参数
			if(strpos($key,'.')) {//更新二维数组的参数
				$arrKey = explode('.',$key);
				$arrConfig[$arrKey[0]][$arrKey[1]] = $value;
				$config = "<?php\nreturn ". var_export($arrConfig,1) .';';
				file_put_contents($path,$config,LOCK_EX);
				return $arrConfig[$arrKey[0]][$arrKey[1]];
			} else {
				//更新对应键值的参数
				$arrConfig[$key] = $value;
				$config = "<?php\nreturn ". var_export($arrConfig,1) .';';
				file_put_contents($path,$config,LOCK_EX);
				return $arrConfig[$key];
			}
		}
	} else {
		return false;//echo '配置文件'.$file.'不存在<br>';
	}
}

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
	//elseif( is_string($val) || is_numeric($val) ) echo $val;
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


/*
功能：多个js或css，合并为一个js或css，并压缩
$arrPath:合并文件数组
$out:输出文件
$cache:是否缓存，默认为false,会输出mo2g.js?1389424132
*/
function file_merger($arrFile,$out,$cache=false) {
	if( empty($arrFile) ) return '';
	$url = STATIC_URL;
	$return = "{$url}merger/{$out}";
	$dir = STATIC_PATH. 'merger/';
	$out = "{$dir}{$out}";
	
	if( substr($arrFile[0],-2) == 'js' ) {
		 $type = 'js';
	} elseif( substr($arrFile[0],-3) == 'css' ) {
		$type = 'css';
	} else {
		return '';
	}

	//调试模式,按常规加载js,css
	if( mPHP::$debug ) {
		$out = '';
		foreach($arrFile as $key => $file) {
			if( $type == 'js' ) {
				$out .= "<script src=\"{$file}\" type=\"text/javascript\"></script>\n";
			} elseif( $type == 'css' ) {
				$out .= "<link href=\"{$file}\" rel=\"stylesheet\" type=\"text/css\">\n";
			}
		}
		return $out;
	}

	//判断是否有文件被修改
	// $flag：0:没有文件被修改;	1:有文件被修改
	if( file_exists($out) ) {
		// $cacheFile = M('cacheFile');
		$cacheFile = new cache\cacheModel('file');
		if( $type == 'js' ) {
			$cacheFile->in('js');
		} else {
			$cacheFile->in('css');
		}
		$arrTime = $cacheFile->get_all();
		$flag = 0;
		foreach($arrFile as $file) {
			$key = strtr($file,'.',',');
			$time = $arrTime[$key] ?? 0;//缓存的最后更新时间
			$filemtime = filemtime(WEB_PATH.$file);//当前文件最后更新时间
			if( $time != $filemtime ) {
				$flag = 1;
				$cacheFile->set($key,$filemtime);//更新缓存
			}
		}
	} else {
		$flag = 1;
	}

	if( $flag ) {
		//当文件不存在,或者子文件被修改,就执行下边的程序
		//正式环境启动压缩
        $str = '';
		foreach($arrFile as $key => $file) {
            $_str = file_get_contents(WEB_PATH.$file);
            if($_str === false) {
                continue;
            }
            $str .= "\n" . $_str;
		}
		
		// 每个进程独立临时文件：共用 tmp 时，并发渲染会让 CSS 合并到一半被 JS 覆盖
		$tmp = $dir . 'tmp.' . getmypid() . '.' . substr(md5($out), 0, 8);
		if( !file_exists($dir) ) mkdir($dir,0755,true);

		if( !isset(mPHP::$CFG['yuicompressor']) ) {
			mPHP::$CFG['yuicompressor'] = LIBS_PATH.'yuicompressor-2.4.8.jar';
		}
		
        file_put_contents($tmp,$str);
		if(mPHP::$CFG['java'] && file_exists(mPHP::$CFG['yuicompressor']) ) {
			//java程序精简文件
			//需要下载yuicompressor-2.4.8.jar，默认放置LIBS_PATH目录中
			//文档地址：http://yui.github.io/yuicompressor/
            // 改用 uglifyjs 压缩 JS
			$tmp_arg = escapeshellarg($tmp);
			$out_arg = escapeshellarg($out . '.part' . getmypid());
			if( $type == 'js' ) {
				// $exec = "java -jar " . mPHP::$CFG['yuicompressor'] . " --type js --charset utf-8 $tmp -o $out";//压缩JS
                $exec = "uglifyjs {$tmp_arg} -c -m  -o {$out_arg} 2>&1";
			} elseif( $type == 'css' ) {
				//$exec = "java -jar ".STATIC_PATH."yuicompressor-2.4.8.jar --type css --charset utf-8 --nomunge --preserve-semi --disable-optimizations $tmp -o $out";//压缩CSS
				// $exec = "java -jar " . mPHP::$CFG['yuicompressor'] . " --type css --charset utf-8 $tmp -o $out";//压缩CSS
                $exec = "uglifycss {$tmp_arg} --output {$out_arg} 2>&1";
			}
			exec($exec,$output) ;
            // 压缩失败时退回未压缩内容，避免线上拿到空/旧文件
            if( is_file($out . '.part' . getmypid()) ) {
                @rename($out . '.part' . getmypid(), $out);
            } else {
                file_put_contents($out, $str);
            }
            @unlink($tmp);
            if( isset($output[0]) ) {
                // mPHP::log('ERROR',json_encode($output,JSON_UNESCAPED_UNICODE));
                mPHP::log('INFO',print_r($output,true));
            }
		} else {
			/*
            推荐使用 uglifyjs uglifycss
			php程序精简文件（测试阶段）
			对于编码不规范的js，可能会报错，例如：
			alert(1)
			alert(2)
			压缩后为
			alert(1) alert(2)
			*/
			$str = preg_replace( '#/\*.+?\*/#s','', $str );//过滤注释 /* */
			$str = preg_replace( '#(?<!http:)(?<!\\\\)(?<!\')(?<!")//(?<!\')(?<!").*\n#','', $str );//过滤注释 //
			$str = preg_replace( '#[\t]+#',' ', $str );//tab替换成空格
            $str = preg_replace( '#[\n\r]{2,}#',"\n", $str );//多个回车合并为一个
			$str = preg_replace( '#\s{2,}#',' ', $str );//两个以上空格合并为一个
			file_put_contents($tmp, $str);
			@rename($tmp, $out);
			@unlink($tmp);
		}
	}
	
	if( $type == 'js' ) return "<script type=\"text/javascript\" src=\"{$return}\"></script>\n";
	elseif( $type == 'css' ) return "<link rel=\"stylesheet\" type=\"text/css\" href=\"{$return}\">\n";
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
