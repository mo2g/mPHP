<?php
/*
作者:moyancheng
创建时间:2015-09-24
最后更新时间:2026-12-23

功能：初始化项目目录与数据库（幂等，仅 CLI 执行）
*/
class initModel {
	/*
	功能：返回需要初始化的目录清单
	来源：框架约定的源码/可写目录 + $CFG['init_dirs']（相对 INDEX_PATH）+ 额外传入目录
	*/
	public static function dirs($extra = array()) {
		$dirs = array();
		foreach( array('CONTROLLERS_PATH','MODELS_PATH','SERVICES_PATH','DAOS_PATH','TPL_PATH','CACHE_PATH','CACHE_HTML_PATH','TPL_C_PATH','LOG_PATH') as $name ) {
			if( defined($name) ) $dirs[] = constant($name);
		}
		if( class_exists('mPHP', false) && is_array(mPHP::$CFG) && !empty(mPHP::$CFG['init_dirs']) && is_array(mPHP::$CFG['init_dirs']) ) {
			foreach( mPHP::$CFG['init_dirs'] as $dir ) $dirs[] = $dir;
		}
		foreach( (array)$extra as $dir ) $dirs[] = $dir;

		$list = array();
		foreach( $dirs as $dir ) {
			$dir = self::normalize($dir);
			if( $dir !== '' ) $list[$dir] = true;
		}
		return array_keys($list);
	}

	/*
	功能：创建缺失目录，已存在则跳过；返回本次新建的目录路径
	*/
	public static function initDirs($dirs = null) {
		if( $dirs === null ) $dirs = self::dirs();
		$created = array();
		foreach( (array)$dirs as $dir ) {
			$dir = self::normalize($dir);
			if( $dir === '' || is_dir($dir) ) continue;
			if( !@mkdir($dir, 0755, true) && !is_dir($dir) ) {
				throw new RuntimeException("目录创建失败：{$dir}");
			}
			$created[] = $dir;
		}
		return $created;
	}

	private static function normalize($dir) {
		$dir = rtrim(str_replace('\\', '/', trim((string)$dir)), '/');
		if( $dir === '' ) return '';
		if( $dir[0] !== '/' && !preg_match('#^[A-Za-z]:/#', $dir) ) {
			$base = defined('INDEX_PATH') ? INDEX_PATH : '';
			$dir = rtrim(str_replace('\\', '/', $base), '/') . '/' . $dir;
		}
		return $dir;
	}

	/*
	功能：初始化数据库，执行 libs/initdata/tables.sql
	注意：SQL 内含 DROP TABLE，会重建数据表，仅允许 CLI 显式调用
	*/
	public static function initDb($file = null) {
		if( PHP_SAPI !== 'cli' ) {
			throw new RuntimeException('initDb 仅允许通过 CLI 执行');
		}
		if( $file === null ) $file = LIBS_PATH . 'initdata/tables.sql';
		if( !is_file($file) ) {
			throw new RuntimeException("SQL 文件不存在：{$file}");
		}
		$db = db::init();
		$db->initDb($file);
		unset($db);
	}
}
