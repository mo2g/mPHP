<?php
/*
作者:moyancheng
创建时间:2015-09-24
最后更新时间:2026-12-23

功能：初始化数据库（全新部署时按 libs/initdata/tables.sql 建表）
*/
class initModel {
	public static function initDb() {
		$db = db::init();
		$db->initDb('initdata/tables.sql');
		unset($db);
	}
}
