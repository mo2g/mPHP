<?php

use PHPUnit\Framework\TestCase;

class InitModelTest extends TestCase
{
    private $testDir;
    private $hadInitDirs = false;
    private $oldInitDirs = null;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/mphp_init_test_' . uniqid() . '/';
        mkdir($this->testDir, 0755, true);
        $this->hadInitDirs = array_key_exists('init_dirs', mPHP::$CFG);
        if ($this->hadInitDirs) {
            $this->oldInitDirs = mPHP::$CFG['init_dirs'];
        }
    }

    protected function tearDown(): void
    {
        if ($this->hadInitDirs) {
            mPHP::$CFG['init_dirs'] = $this->oldInitDirs;
        } else {
            unset(mPHP::$CFG['init_dirs']);
        }
        $this->removeDir($this->testDir);
    }

    private function removeDir($dir)
    {
        $dir = rtrim($dir, '/\\') . '/';
        if (!is_dir($dir)) return;
        foreach ((array)glob($dir . '*') as $item) {
            is_dir($item) ? $this->removeDir($item) : unlink($item);
        }
        rmdir($dir);
    }

    public function testInitDirsCreatesNestedDirectoriesAndIsIdempotent()
    {
        $dirs = [$this->testDir . 'a/b/c', $this->testDir . 'd'];
        $created = initModel::initDirs($dirs);
        $this->assertSame($dirs, $created);
        $this->assertDirectoryExists($this->testDir . 'a/b/c');
        $this->assertDirectoryExists($this->testDir . 'd');
        $this->assertSame([], initModel::initDirs($dirs));
    }

    public function testInitDirsThrowsWhenTargetIsFile()
    {
        $file = $this->testDir . 'occupied';
        file_put_contents($file, 'x');
        $this->expectException(RuntimeException::class);
        initModel::initDirs([$file]);
    }

    public function testDirsMergesDefaultsConfigAndExtra()
    {
        mPHP::$CFG['init_dirs'] = ['uploads', $this->testDir . 'custom/'];
        $dirs = initModel::dirs([$this->testDir . 'extra']);
        $this->assertContains(rtrim(CACHE_PATH, '/'), $dirs);
        $this->assertContains(rtrim(LOG_PATH, '/'), $dirs);
        $this->assertContains(rtrim(INDEX_PATH, '/') . '/uploads', $dirs);
        $this->assertContains($this->testDir . 'custom', $dirs);
        $this->assertContains($this->testDir . 'extra', $dirs);
    }

    public function testCliCreatesStandardSkeleton()
    {
        $root = $this->testDir . 'app/';
        mkdir($root, 0755, true);
        $cmd = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg(dirname(__DIR__) . '/bin/mphp-init') . ' '
            . escapeshellarg('--root=' . $root) . ' 2>&1';
        exec($cmd, $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
        $this->assertDirectoryExists($root . 'libs/controllers');
        $this->assertDirectoryExists($root . 'libs/models');
        $this->assertDirectoryExists($root . 'libs/tpl');
        $this->assertDirectoryExists($root . 'libs/cache/tpl_c');
        $this->assertDirectoryExists($root . 'libs/logs');
    }
}
