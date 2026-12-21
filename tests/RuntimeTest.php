<?php

use PHPUnit\Framework\TestCase;

class RuntimeTest extends TestCase
{
    private $mPHP;

    protected function setUp(): void
    {
        mPHP::$CFG = $GLOBALS['CFG'] ?? [];
        mPHP::$CFG['router'] = [];
        mPHP::$CFG['input_escape'] = '';
        mPHP::$log_buffers = [];
        mPHP::$log_buffer_size = 0;
        mPHP::$log_writing = false;
        $_SERVER['PATH_INFO'] = '';
        $_SERVER['REQUEST_URI'] = '';
        $_SERVER['QUERY_STRING'] = '';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
        $_GET = ['c' => 'unitdemo', 'a' => 'ok'];
        if (!in_array(['mPHP', 'autoLoader'], spl_autoload_functions() ?: [], true)) {
            spl_autoload_register(['mPHP', 'autoLoader']);
        }
        $this->mPHP = (new ReflectionClass('mPHP'))->newInstanceWithoutConstructor();
    }

    protected function tearDown(): void
    {
        $_GET = [];
        mPHP::flushLogs();
        foreach (glob(LOG_PATH . '*.log') ?: [] as $file) {
            @unlink($file);
        }
    }

    public function testRunInvokesControllerAction(): void
    {
        ob_start();
        $this->mPHP->run();
        $output = ob_get_clean();
        $this->assertSame('unitdemo-ok', $output);
    }

    public function testRunRejectsControllerWithPathTraversal(): void
    {
        $_GET = ['c' => '../../admin/libs/controllers/auth', 'a' => 'login'];
        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('控制器不存在');
        $this->mPHP->run();
    }

    public function testRunRejectsInvalidAction(): void
    {
        $_GET = ['c' => 'unitdemo', 'a' => 'ok/../x'];
        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Action 不存在');
        $this->mPHP->run();
    }

    public function testRunUnknownControllerThrows404(): void
    {
        $_GET = ['c' => 'unit_missing_ctrl', 'a' => 'index'];
        try {
            $this->mPHP->run();
            $this->fail('expected NotFoundException');
        } catch (NotFoundException $e) {
            $this->assertSame(404, $e->status);
            $this->assertStringContainsString('unit_missing_ctrlController', $e->getMessage());
        }
    }

    public function testRunUnknownActionThrows404(): void
    {
        $_GET = ['c' => 'unitdemo', 'a' => 'missing'];
        try {
            $this->mPHP->run();
            $this->fail('expected NotFoundException');
        } catch (NotFoundException $e) {
            $this->assertSame(404, $e->status);
            $this->assertStringContainsString('unitdemoController::missingAction', $e->getMessage());
        }
    }

    public function testAutoLoaderRejectsIllegalClassName(): void
    {
        try {
            mPHP::autoLoader('../../evil');
            $this->fail('expected HttpException');
        } catch (HttpException $e) {
            $this->assertSame(500, $e->status);
            $this->assertSame('非法的类名', $e->getMessage());
        }
    }
}
