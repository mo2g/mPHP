<?php

use PHPUnit\Framework\TestCase;

class ViewTest extends TestCase
{
    private $name = 'unit_view_tpl';
    private $tplFile;

    protected function setUp(): void
    {
        mPHP::$CFG = $GLOBALS['CFG'] ?? [];
        mPHP::$CFG['template'] = ['tag_left' => '<!--#', 'tag_right' => '#-->'];
        mPHP::$log_buffers = [];
        mPHP::$log_buffer_size = 0;
        mPHP::$log_writing = false;
        $this->tplFile = TPL_PATH . $this->name . '.tpl.html';
        $this->cleanup();
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        mPHP::flushLogs();
        foreach (glob(LOG_PATH . '*.log') ?: [] as $file) {
            @unlink($file);
        }
    }

    private function cleanup(): void
    {
        @unlink($this->tplFile);
        @unlink(TPL_C_PATH . $this->name . '.tpl.php');
    }

    public function testCompileConvertsTagsAndLayout(): void
    {
        $v = new view();
        $compiled = $v->tplCompile("<!--# layout : base #-->\n<!--# echo \$title; #-->");
        $this->assertStringContainsString("\$this->_include('base')", $compiled);
        $this->assertStringContainsString('<?php', $compiled);
        $this->assertStringContainsString('echo $title;', $compiled);
        $this->assertStringContainsString('?>', $compiled);
        $this->assertStringNotContainsString('<!--#', $compiled);
    }

    public function testRenderTemplateWithDataAndExtrSkip(): void
    {
        file_put_contents($this->tplFile, '<h1><!--# echo $title; #--></h1><p><!--# echo $tpl; #--></p><i><?php echo isset($undefined) ? "set" : "unset"; ?></i>');
        $v = new view();
        $v->data = ['title' => 'Hello', 'tpl' => 'hacked'];

        ob_start();
        $v->loadTpl($this->name);
        $html = ob_get_clean();

        $this->assertSame('<h1>Hello</h1><p>' . $this->name . '</p><i>unset</i>', $html);
        $this->assertFileExists(TPL_C_PATH . $this->name . '.tpl.php');
        $this->assertSame(1, $v->includeCount);
    }

    public function testTemplateRecompilesWhenModified(): void
    {
        file_put_contents($this->tplFile, 'v1:<!--# echo $name; #-->');
        touch($this->tplFile, time() - 100);

        $v = new view();
        $v->data = ['name' => 'first'];
        ob_start();
        $v->loadTpl($this->name);
        $this->assertSame('v1:first', ob_get_clean());

        file_put_contents($this->tplFile, 'v2:<!--# echo $name; #-->');
        touch($this->tplFile, time() + 10);
        $compiledMtime = filemtime(TPL_C_PATH . $this->name . '.tpl.php');
        $this->assertNotSame(filemtime($this->tplFile), $compiledMtime);

        $v->data = ['name' => 'second'];
        ob_start();
        $v->loadTpl($this->name);
        $this->assertSame('v2:second', ob_get_clean());
    }

    public function testMissingTemplateFallsBackGracefully(): void
    {
        $v = new view();
        ob_start();
        $v->loadTpl('unit_missing_template_xyz');
        $html = ob_get_clean();
        $this->assertStringContainsString('模版文件不存在', $html);
    }

    public function testIllegalTemplateNameIsRejected(): void
    {
        $v = new view();
        ob_start();
        $v->loadTpl('../../etc/passwd');
        $html = ob_get_clean();
        $this->assertStringContainsString('模版文件不存在', $html);
        $this->assertStringNotContainsString('root:', $html);

        mPHP::flushLogs();
        $file = LOG_PATH . 'WARNING-' . date('Y-m-d') . '.log';
        $this->assertFileExists($file);
        $this->assertStringContainsString('非法的模版名', (string)file_get_contents($file));
    }
}
