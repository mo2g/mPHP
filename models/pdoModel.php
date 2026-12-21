<?php
/*
作者:moyancheng
创建时间:2013-04-01
最后更新时间:2026-12-21
*/

class pdoModel {
	public $db = null;
	public $result = null;
	public $select;
	public $table;
	public $condition;
	public $order;
	public $limit;
	public $sql;

	public $link;
	public $user;
	public $pass;
	public $charset;

	private $lastError = '';
	private $persistent = true;

	public function __construct($arrConfig) {
		$this->link = self::buildDsn($arrConfig);
		$this->user = isset($arrConfig['user']) ? $arrConfig['user'] : '';
		$this->pass = isset($arrConfig['password']) ? $arrConfig['password'] : '';
		$this->charset = isset($arrConfig['charset']) ? $arrConfig['charset'] : '';
		$this->persistent = !array_key_exists('persistent', $arrConfig) || (bool)$arrConfig['persistent'];
		$this->connect();
	}

	// 生成 PDO DSN：mysql 使用 host/port/dbname/charset；sqlite 使用 dbname 作为文件路径
	public static function buildDsn($arrConfig) {
		$type = isset($arrConfig['type']) && $arrConfig['type'] !== '' ? $arrConfig['type'] : 'mysql';
		if( $type === 'sqlite' ) {
			return 'sqlite:' . (isset($arrConfig['dbname']) ? $arrConfig['dbname'] : ':memory:');
		}
		$host = isset($arrConfig['host']) && $arrConfig['host'] !== '' ? $arrConfig['host'] : '127.0.0.1';
		$port = isset($arrConfig['port']) && $arrConfig['port'] !== '' ? (int)$arrConfig['port'] : 3306;
		$name = isset($arrConfig['dbname']) ? $arrConfig['dbname'] : '';
		$dsn = "{$type}:host={$host};port={$port};dbname={$name}";
		if( !empty($arrConfig['charset']) ) $dsn .= ';charset=' . $arrConfig['charset'];
		return $dsn;
	}

	public function connect() {
		try {
			$options = array(
				PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			);
			if( $this->persistent ) $options[PDO::ATTR_PERSISTENT] = true;
			$this->db = new PDO($this->link, $this->user, $this->pass, $options);
			$this->lastError = '';
			return true;
		} catch( PDOException $e ) {
			$this->db = null;
			$this->logError('PDO Connection failed: ' . $e->getMessage());
			return false;
		}
	}

	// 判断异常是否属于连接中断（MySQL 2006/2013/2055 或底层连接错误）
	private function isConnectionError(PDOException $e) {
		$code = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
		if( in_array($code, array(2006, 2013, 2055), true) ) return true;
		$msg = strtolower($e->getMessage());
		foreach( array('server has gone away', 'lost connection', 'packets out of order', 'broken pipe', 'no connection', 'connection reset') as $needle ) {
			if( strpos($msg, $needle) !== false ) return true;
		}
		return false;
	}

	private function reconnect() {
		$this->db = null;
		return $this->connect();
	}

	private function logError($message, $sql = '') {
		if( class_exists('mPHP', false) ) {
			$context = $sql === '' ? array() : array('sql' => $sql);
			mPHP::log('ERROR', $message, $context);
		} else {
			mlog($message);
		}
	}

	private function unavailable() {
		throw new HttpException(503, '服务暂不可用');
	}

	private function quoteIdentifier($name) {
		if( preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) ) {
			return "`{$name}`";
		}
		return $name;
	}

	private function quoteValue($value) {
		if( $value === null ) return 'NULL';
		if( is_bool($value) ) return $value ? '1' : '0';
		if( is_int($value) || is_float($value) ) return (string)$value;
		if( $this->db ) return $this->db->quote((string)$value);
		return "'" . addslashes((string)$value) . "'";
	}

	private function buildCondition($condition) {
		if( !is_array($condition) ) return $condition;
		$parts = [];
		foreach($condition as $key => $val) {
			$op = '=';
			$value = $val;
			if( is_array($val) ) {
				$op = isset($val['op']) ? strtoupper(trim($val['op'])) : $op;
				$value = array_key_exists('value',$val) ? $val['value'] : null;
			}

			$column = $this->quoteIdentifier($key);
			if( $value === null ) {
				if( $op === '!=' || $op === '<>' ) {
					$parts[] = "{$column} IS NOT NULL";
				} else {
					$parts[] = "{$column} IS NULL";
				}
				continue;
			}

			if( $op === 'IN' && is_array($value) ) {
				$in_vals = [];
				foreach($value as $v) $in_vals[] = $this->quoteValue($v);
				$parts[] = "{$column} IN (" . implode(',', $in_vals) . ")";
				continue;
			}

			$allowed_ops = ['=','>','<','>=','<=','!=','<>','LIKE'];
			if( !in_array($op,$allowed_ops,true) ) $op = '=';
			$parts[] = "{$column} {$op} " . $this->quoteValue($value);
		}
		return implode(' AND ', $parts);
	}

	private function profile($strSql, $start, $rows, $err) {
		if( class_exists('sqlProfiler', false) && sqlProfiler::enabled() ) {
			sqlProfiler::record($strSql, (microtime(true) - $start) * 1000, $rows, $err);
		}
	}

	/**
	 * 统一 SQL 执行入口：异常在此收口为 false + lastError，
	 * 连接中断时仅对查询重连重试一次（写操作不自动重试，避免重复写入）
	 */
	private function runQuery($strSql) {
		$start = microtime(true);
		try {
			$result = $this->db->query($strSql);
			$this->lastError = '';
			$this->profile($strSql, $start, $result ? $result->rowCount() : 0, false);
			return $result;
		} catch( PDOException $e ) {
			$this->lastError = $e->getMessage();
			$this->profile($strSql, $start, 0, true);
			if( $this->isConnectionError($e) && $this->reconnect() ) {
				try {
					$result = $this->db->query($strSql);
					$this->lastError = '';
					return $result;
				} catch( PDOException $e2 ) {
					$this->lastError = $e2->getMessage();
				}
			}
			return false;
		}
	}

	private function runExec($strSql) {
		$start = microtime(true);
		try {
			$result = $this->db->exec($strSql);
			$this->lastError = '';
			$this->profile($strSql, $start, $result === false ? 0 : (int)$result, $result === false);
			return $result;
		} catch( PDOException $e ) {
			$this->lastError = $e->getMessage();
			$this->profile($strSql, $start, 0, true);
			if( $this->isConnectionError($e) ) $this->reconnect();
			return false;
		}
	}

	public function query($strSql) {
		if( !$this->db ) $this->unavailable();
		$this->sql = $strSql;
		$this->result = $this->runQuery($strSql);
		return $this;
	}

	public function exec($strSql) {
		if( !$this->db ) $this->unavailable();
		$this->sql = $strSql;
		$this->result = $this->runExec($strSql);
		return $this->result;
	}

	//查询数据
	public function select($select,$table,$condition = '',$order = array(), $limit = '') {
		if( !$this->db ) $this->unavailable();
		if( isset($GLOBALS['CFG']['db']['select']['totle']) ) ++$GLOBALS['CFG']['db']['select']['totle'];
		$condition = $this->buildCondition($condition);
		if( is_array($order) && isset($order['order']) && ( $order['order'] == 'desc' || $order['order'] == 'asc' ) && isset($order['field']) ) {
			$order = "order by $order[field] $order[order]";
		} elseif( is_string($order) ) {
			$order = "order by {$order}";
		} else $order = '';
		$this->sql = $strSql = $condition == '' ?
			"select $select
			from $table
			$order
			$limit"
			:
			"select $select
			from $table
			where $condition
			$order
			$limit";
		if($this->result = $this->runQuery($strSql)) {
			return $this;
		}
		if( isset($GLOBALS['CFG']['db']['select']['error']) ) ++$GLOBALS['CFG']['db']['select']['error'];
		$this->error($strSql);
		return $this;
	}
	//一次性获取数据
	public function fetch_all() {
		$arrData = array();
		if( $this->result ) {
			$arrData = $this->result->fetchAll(PDO::FETCH_ASSOC);
		}
		return $arrData;
	}
	
	public function fetch() {
		$arrData = array();
		if( $this->result ) {
			$arrData = $this->result->fetch(PDO::FETCH_ASSOC);
		}
		return $arrData;
	}
	
		/*
	一次插入一条数据：insert into table (id,title) values ('1','标题')；
	用第一种方法：
	$arrData = array('id'=>1,'title'=>'标题');
	$this->insert('table',$arrData); 
	一次插入多条数据：insert into table (id,title) values ('1','标题'),('2','标题2')；
	用第二种方法：
	$arrData = array(array('id'=>1,'title'=>'标题'),array('id'=>2,'title'=>'标题2'));
	$this->insert('table',$arrData,1); 
	*/
	public function insert($table,$arrData,$true = false) {
		if( !$this->db ) $this->unavailable();
		if( isset($GLOBALS['CFG']['db']['insert']['totle']) ) ++$GLOBALS['CFG']['db']['insert']['totle'];
		$name = $values = '';
		$flag = $flagV = 1;
		if($true) {
			foreach($arrData as $arr) {
				$values .= $flag ? '(' : ',(';
				foreach($arr as $key => $value) {
					if($flagV) {
						if($flag) $name .= $this->quoteIdentifier($key);
						$values .= $this->quoteValue($value);
						$flagV = 0;
					} else {
						if($flag) $name .= ',' . $this->quoteIdentifier($key);
						$values .= ',' . $this->quoteValue($value);
					}
				}
				$values .= ') ';
				$flag = 0;
				$flagV = 1;
			}
		} else {
			foreach($arrData as $key => $value) {
				if($flagV) {
					$name = $this->quoteIdentifier($key);
					$values = '(' . $this->quoteValue($value);
					$flagV = 0;
				} else {
					$name .= ',' . $this->quoteIdentifier($key);
					$values .= ',' . $this->quoteValue($value);
				}
			}
			$values .= ") ";
		}

		$this->sql = $strSql = "insert into $table ($name) values $values";
		if( ($this->result = $this->exec($strSql) ) > 0 ) {
			return $this;
		}
		if( isset($GLOBALS['CFG']['db']['insert']['error']) ) ++$GLOBALS['CFG']['db']['insert']['error'];
		$this->error($strSql);
		return false;
	}

	// 兼容旧接口：自动识别单条/多条数据
	public function insert2($table,$arrData) {
		return $this->insert($table,$arrData,is_array(current($arrData)));
	}
	
	/*
	如果实现sql语句：update table set title = '新标题' where id = '1';
	按下边操作即可
	$arrData = array('title'=>'新标题');
	$this->update('table',$arrData,"id = '1'");
	*/
	public function update($table,$arrData,$condition) {
		if( !$this->db ) $this->unavailable();
		$flag = 1;
		$data = '';
		foreach($arrData as $key => $value) {
			if($flag) {
				$data = $this->quoteIdentifier($key) . ' = ' . $this->quoteValue($value);
				$flag = 0;
			} else $data .= ',' . $this->quoteIdentifier($key) . ' = ' . $this->quoteValue($value);
		}
		$condition = $this->buildCondition($condition);
		if( isset($GLOBALS['CFG']['db']['update']['totle']) ) ++$GLOBALS['CFG']['db']['update']['totle'];
		$this->sql = $strSql = "update $table set $data where $condition";
		$this->result = $this->exec($strSql);
		if( $this->result !== false) {
			return $this->result;
		}
		if( isset($GLOBALS['CFG']['db']['update']['error']) ) ++$GLOBALS['CFG']['db']['update']['error'];
		$this->error($strSql);
		return false;
	}
	
	//根据提供的表名与条件删除数据
	public function delete($table,$condition) {
		if( !$this->db ) $this->unavailable();
		if( isset($GLOBALS['CFG']['db']['delete']['totle']) ) ++$GLOBALS['CFG']['db']['delete']['totle'];
		$condition = $this->buildCondition($condition);
		$this->sql = $strSql = "delete from $table where $condition";
		$this->result = $this->exec($strSql);
		if( $this->result !== false) {
			return $this->result;
		}
		if( isset($GLOBALS['CFG']['db']['delete']['error']) ) ++$GLOBALS['CFG']['db']['delete']['error'];
		$this->error($strSql);
		return false;
	}
	
	//返回最后插入数据的id
	public function insert_id($flag = '') {
		if( !$this->db ) $this->unavailable();
		return $this->db->lastInsertId($flag);
	}
	
	//提示错误信息
	private function error($strSql) {
		$errMsg = $this->lastError !== '' ? $this->lastError : 'Unknown database error';
		$this->logError('SQL_ERROR: ' . $errMsg, $strSql);
		if( !empty($GLOBALS['CFG']['debug']) ) {
			echo "<div style='color:red;'>SQL_ERROR: {$errMsg}</div><br>SQL: {$strSql}";
		}
	}
	
	/*
	功能：根据写好的sql语句初始化数据库
	$file:sql文件
	*/
	public function initDb($file) {
		global $CFG;
		$strSql = file_get_contents($file);//获取sql语句
		$strSql = str_replace('@table_prefix@',$CFG['table_prefix'],$strSql);//替换数据表前缀
		$strSql = str_replace('@engine@',$CFG['engine'],$strSql);//替换数据表引擎
		$strSql = str_replace('@charset@',$CFG['charset'],$strSql);//替换数据表字符集
		$arrSql = explode(';',$strSql);
		$this->beginTransaction();
		foreach( $arrSql as $sql ) {
			if( trim($sql) === '' ) continue;
			$this->query($sql);//写入数据库
			if( $this->result === false ) {
				$this->rollBack();
				throw new RuntimeException('initDb failed: ' . $this->lastError);
			}
		}
		$this->commit();
	}
	
	/*
	功能：
	1：提高执行多条exec语句效率
	2：设定回滚起点
	*/
	public function beginTransaction() {
		if( !$this->db ) $this->unavailable();
		return $this->db->beginTransaction();
	}
	/*
	功能：
	1：提高执行多条exec语句效率
	2：如果出错，则回滚到起点
	*/
	public function commit() {
		if( $this->db->commit() !== TRUE ) {
			 $this->rollBack();
			 return false;
		} else {
			return true;
		}
	}
	
	/*
	功能：回滚到起点
	*/
	public function rollBack(){
		return $this->db->rollBack();
	}

}
