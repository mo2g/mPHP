<?php

use PHPUnit\Framework\TestCase;

class HelpersTest extends TestCase
{
    /**
     * Test M() returns singleton model instances
     */
    public function testMSingleton()
    {
        // strModel is a simple model with no constructor deps
        $m1 = M('str');
        $m2 = M('str');
        $this->assertSame($m1, $m2, 'M() should return the same instance');
        $this->assertInstanceOf('strModel', $m1);
    }

    /**
     * Test P() outputs variable (capture output)
     */
    public function testPOutputsVariable()
    {
        // P() with $true=false should not call exit
        ob_start();
        P(['a' => 1, 'b' => 2], false);
        $output = ob_get_clean();

        $this->assertStringContainsString('<pre>', $output);
        $this->assertStringContainsString('[a] => 1', $output);
        $this->assertStringContainsString('[b] => 2', $output);
    }

    /**
     * Test mlog() writes to log file
     */
    public function testMlog()
    {
        $logFile = sys_get_temp_dir() . '/mphp_test_mlog_' . uniqid() . '.log';
        mlog('test message', $logFile);

        $this->assertFileExists($logFile);
        $content = file_get_contents($logFile);
        $this->assertStringContainsString('test message', $content);
        $this->assertStringContainsString('date：', $content);

        unlink($logFile);
    }

    /**
     * Test mini_html() compresses HTML
     */
    public function testMiniHtml()
    {
        $html = "<div>\n\t<p>  Hello  </p>\n\t<p>  World  </p>\n</div>";
        $result = mini_html($html);

        // Should have no newlines/tabs between tags
        $this->assertStringNotContainsString("\n", $result);
        $this->assertStringNotContainsString("\t", $result);
        // Content should be preserved
        $this->assertStringContainsString('Hello', $result);
        $this->assertStringContainsString('World', $result);
    }

    /**
     * Test mini_html() preserves <pre> blocks
     */
    public function testMiniHtmlPreservesPre()
    {
        $html = "<div>text</div>\n<pre>\n\tcode\n\tindented\n</pre>\n<div>more</div>";
        $result = mini_html($html);

        // Pre content should keep its formatting
        $this->assertStringContainsString("code\n\tindented", $result);
    }

    /**
     * Test mini_html() removes HTML comments
     */
    public function testMiniHtmlRemovesComments()
    {
        $html = '<div><!-- This is a comment -->content</div>';
        $result = mini_html($html);

        $this->assertStringNotContainsString('This is a comment', $result);
        $this->assertStringContainsString('content', $result);
    }
}
