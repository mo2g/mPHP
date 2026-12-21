<?php

use PHPUnit\Framework\TestCase;

class ApplicationTest extends TestCase
{
    protected function setUp(): void
    {
        mPHP::$CFG = $GLOBALS['CFG'] ?? [];
        mPHP::$response = new Response();
        mPHP::$errorRenderer = null;
        mPHP::$debug = false;
        mPHP::$log_buffers = [];
        mPHP::$log_buffer_size = 0;
        mPHP::$log_writing = false;
        foreach (glob(LOG_PATH . '*.log') ?: [] as $file) {
            @unlink($file);
        }
    }

    protected function tearDown(): void
    {
        mPHP::$errorRenderer = null;
        mPHP::flushLogs();
        foreach (glob(LOG_PATH . '*.log') ?: [] as $file) {
            @unlink($file);
        }
    }

    private function runner(callable $fn)
    {
        return new class($fn) {
            private $fn;
            public function __construct($fn) { $this->fn = $fn; }
            public function run() { return call_user_func($this->fn); }
        };
    }

    public function testResponseLocationDefaultsTo302(): void
    {
        $r = new Response();
        $r->setHeader('Location', '/login');
        $this->assertSame(302, $r->status);
        $this->assertSame('/login', $r->headers['Location']);
    }

    public function testResponseKeepsExplicitRedirectStatus(): void
    {
        $r = new Response();
        $r->setStatus(301)->setHeader('Location', '/moved');
        $this->assertSame(301, $r->status);
    }

    public function testResponseAddHeaderCollectsValues(): void
    {
        $r = new Response();
        $r->addHeader('Set-Cookie', 'a=1');
        $r->addHeader('Set-Cookie', 'b=2');
        $this->assertSame(['a=1', 'b=2'], $r->headers['Set-Cookie']);

        $r->setCookie('sid', 'xyz', 0, '/', '', true, true);
        $this->assertCount(1, $r->cookies);
        $this->assertTrue($r->cookies[0]['httponly']);
        $this->assertTrue($r->cookies[0]['secure']);
        $this->assertSame('xyz', $r->cookies[0]['value']);
    }

    public function testHandleRedirectException(): void
    {
        $response = Application::handle($this->runner(function () {
            throw new RedirectException('/target', 301);
        }));
        $this->assertSame(301, $response->status);
        $this->assertSame('/target', $response->headers['Location']);
        $this->assertSame('', $response->body);
    }

    public function testHandleStopExceptionKeepsBufferedOutput(): void
    {
        $response = Application::handle($this->runner(function () {
            echo 'partial';
            throw new StopException();
        }));
        $this->assertSame(200, $response->status);
        $this->assertSame('partial', $response->body);
    }

    public function testHandleHttpExceptionUsesBuiltinFallback(): void
    {
        $response = Application::handle($this->runner(function () {
            throw new NotFoundException('页面走丢了 <script>');
        }));
        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('<h1>404</h1>', $response->body);
        $this->assertStringContainsString('页面走丢了 &lt;script&gt;', $response->body);
        $this->assertStringNotContainsString('<script>', $response->body);
    }

    public function testErrorRendererHandlesException(): void
    {
        mPHP::setErrorRenderer(function ($e) {
            echo 'custom:' . $e->status;
            return true;
        });
        $response = Application::handle($this->runner(function () {
            throw new ForbiddenException();
        }));
        $this->assertSame(403, $response->status);
        $this->assertSame('custom:403', $response->body);
    }

    public function testErrorRendererReturningFalseFallsBack(): void
    {
        mPHP::setErrorRenderer(function ($e) {
            echo 'ignored';
            return false;
        });
        $response = Application::handle($this->runner(function () {
            throw new BadRequestException('bad input');
        }));
        $this->assertSame(400, $response->status);
        $this->assertStringContainsString('<h1>400</h1>', $response->body);
        $this->assertStringContainsString('bad input', $response->body);
    }

    public function testErrorRendererExceptionFallsBack(): void
    {
        mPHP::setErrorRenderer(function ($e) {
            throw new RuntimeException('renderer broken');
        });
        $response = Application::handle($this->runner(function () {
            throw new NotFoundException();
        }));
        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('<h1>404</h1>', $response->body);
    }

    public function testHandleThrowableHidesDetailsWhenDebugOff(): void
    {
        $response = Application::handle($this->runner(function () {
            throw new RuntimeException('secret detail');
        }));
        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('<h1>500</h1>', $response->body);
        $this->assertStringNotContainsString('secret detail', $response->body);

        mPHP::flushLogs();
        $file = LOG_PATH . 'ERROR-' . date('Y-m-d') . '.log';
        $this->assertFileExists($file);
        $this->assertStringContainsString('secret detail', (string)file_get_contents($file));
    }

    public function testHandleThrowableShowsDetailsInDebug(): void
    {
        mPHP::$debug = true;
        $response = Application::handle($this->runner(function () {
            throw new RuntimeException('debug detail');
        }));
        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('debug detail', $response->body);
        $this->assertStringContainsString('RuntimeException', $response->body);
    }
}
