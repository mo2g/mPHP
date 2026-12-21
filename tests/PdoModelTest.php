<?php

use PHPUnit\Framework\TestCase;

class PdoModelTest extends TestCase
{
    /** @var pdoModel */
    private $db;

    protected function setUp(): void
    {
        mPHP::$CFG = $GLOBALS['CFG'] ?? [];
        mPHP::$log_buffers = [];
        mPHP::$log_buffer_size = 0;
        mPHP::$log_writing = false;
        $GLOBALS['CFG']['debug'] = false;

        $this->db = new pdoModel(['type' => 'sqlite', 'dbname' => ':memory:', 'persistent' => false]);
        $this->db->exec('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, score INTEGER)');
    }

    protected function tearDown(): void
    {
        $this->db = null;
        $GLOBALS['CFG']['debug'] = true;
        mPHP::flushLogs();
        foreach (glob(LOG_PATH . '*.log') ?: [] as $file) {
            @unlink($file);
        }
    }

    public function testBuildDsnMysqlIncludesPortAndCharset(): void
    {
        $dsn = pdoModel::buildDsn([
            'type' => 'mysql', 'host' => 'db.local', 'port' => '3307',
            'dbname' => 'app', 'charset' => 'utf8mb4',
        ]);
        $this->assertSame('mysql:host=db.local;port=3307;dbname=app;charset=utf8mb4', $dsn);
    }

    public function testBuildDsnDefaults(): void
    {
        $this->assertSame('mysql:host=127.0.0.1;port=3306;dbname=', pdoModel::buildDsn([]));
        $this->assertSame('sqlite:/tmp/a.db', pdoModel::buildDsn(['type' => 'sqlite', 'dbname' => '/tmp/a.db']));
        $this->assertSame('sqlite::memory:', pdoModel::buildDsn(['type' => 'sqlite']));
    }

    public function testInsertSelectUpdateDelete(): void
    {
        $ret = $this->db->insert('items', ['name' => "o'reilly", 'score' => 10]);
        $this->assertInstanceOf('pdoModel', $ret);
        $this->assertSame('1', $this->db->insert_id());

        $this->db->insert('items', ['name' => 'b', 'score' => 20]);
        $this->db->insert('items', ['name' => 'c', 'score' => null]);

        $rows = $this->db->select('*', 'items', ['score' => 20])->fetch_all();
        $this->assertCount(1, $rows);
        $this->assertSame('b', $rows[0]['name']);
        $this->assertSame(20, (int)$rows[0]['score']);

        $rows = $this->db->select('*', 'items', ['score' => null])->fetch_all();
        $this->assertCount(1, $rows);
        $this->assertSame('c', $rows[0]['name']);

        $rows = $this->db->select('*', 'items', ['score' => ['op' => '!=', 'value' => null]])->fetch_all();
        $this->assertCount(2, $rows);

        $rows = $this->db->select('*', 'items', ['id' => ['op' => 'IN', 'value' => [1, 3]]], ['field' => 'id', 'order' => 'desc'])->fetch_all();
        $this->assertSame(['c', "o'reilly"], array_column($rows, 'name'));

        $row = $this->db->select('*', 'items', '', ['field' => 'id', 'order' => 'desc'], 'limit 1')->fetch();
        $this->assertSame('c', $row['name']);

        $affected = $this->db->update('items', ['name' => 'bb', 'score' => 21], ['id' => 2]);
        $this->assertSame(1, $affected);
        $row = $this->db->select('name,score', 'items', ['id' => 2])->fetch();
        $this->assertSame('bb', $row['name']);
        $this->assertSame(21, (int)$row['score']);

        $affected = $this->db->delete('items', ['id' => 1]);
        $this->assertSame(1, $affected);
        $this->assertCount(2, $this->db->select('*', 'items')->fetch_all());
    }

    public function testInsert2SupportsBatchRows(): void
    {
        $ret = $this->db->insert2('items', [
            ['name' => 'x', 'score' => 1],
            ['name' => 'y', 'score' => 2],
        ]);
        $this->assertInstanceOf('pdoModel', $ret);
        $this->assertCount(2, $this->db->select('*', 'items')->fetch_all());

        $ret = $this->db->insert2('items', ['name' => 'z', 'score' => 3]);
        $this->assertInstanceOf('pdoModel', $ret);
        $this->assertCount(3, $this->db->select('*', 'items')->fetch_all());
    }

    public function testTransactionCommitAndRollback(): void
    {
        $this->db->beginTransaction();
        $this->db->insert('items', ['name' => 'rolled', 'score' => 1]);
        $this->db->rollBack();
        $this->assertCount(0, $this->db->select('*', 'items')->fetch_all());

        $this->db->beginTransaction();
        $this->db->insert('items', ['name' => 'kept', 'score' => 2]);
        $this->assertTrue($this->db->commit());
        $this->assertCount(1, $this->db->select('*', 'items')->fetch_all());
    }

    public function testQueryErrorIsReportedWithoutThrowing(): void
    {
        $GLOBALS['CFG']['debug'] = false;
        $this->db->select('*', 'missing_table');
        $this->assertFalse($this->db->result);
        $this->assertSame([], $this->db->fetch_all());
        $this->assertSame([], $this->db->fetch());
        $this->assertGreaterThanOrEqual(1, $GLOBALS['CFG']['db']['select']['error']);
    }

    public function testConnectionFailureFallsBackTo503(): void
    {
        $db = new pdoModel([
            'type' => 'sqlite',
            'dbname' => '/nonexistent_dir_' . uniqid() . '/db.sqlite',
            'persistent' => false,
        ]);
        $this->assertNull($db->db);

        try {
            $db->query('select 1');
            $this->fail('expected HttpException');
        } catch (HttpException $e) {
            $this->assertSame(503, $e->status);
        }
    }
}
