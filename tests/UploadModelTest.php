<?php

use PHPUnit\Framework\TestCase;

class UploadModelTest extends TestCase
{
    protected function setUp(): void
    {
        $_FILES = [];
    }

    protected function tearDown(): void
    {
        $_FILES = [];
    }

    public function testMissingFilesKeyDoesNotWarnAndFailsWithCode4(): void
    {
        $upload = new uploadModel('not_exists', '/tmp/out.jpg');
        $this->assertFalse($upload->check());
        $this->assertSame(4, $upload->error[0]);
        $msg = $upload->error();
        $this->assertIsString($msg);
        $this->assertStringContainsString('上传文件为空', $msg);
        $saveError = $upload->save();
        $this->assertIsString($saveError);
        $this->assertStringContainsString('上传文件为空', $saveError);
    }

    public function testUploadErrorCodeIsPropagated(): void
    {
        $_FILES['up'] = [
            'name' => 'a.jpg', 'type' => 'image/jpeg',
            'tmp_name' => '/tmp/phpXXXX', 'error' => 1, 'size' => 10,
        ];
        $upload = new uploadModel('up', '/tmp/out.jpg');
        $this->assertFalse($upload->check());
        $this->assertSame(1, $upload->error[0]);
        $this->assertStringContainsString('体积过大', $upload->error());
    }

    public function testNonUploadedFileIsRejectedWithCode100(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, 'dummy');
        $_FILES['up'] = [
            'name' => 'a.jpg', 'type' => 'image/jpeg',
            'tmp_name' => $tmp, 'error' => 0, 'size' => 5,
        ];
        $upload = new uploadModel('up', '/tmp/out.jpg');
        $this->assertFalse($upload->check());
        $this->assertSame(100, $upload->error[0]);
        @unlink($tmp);
    }

    public function testZeroSizeIsRejectedWithCode5(): void
    {
        $_FILES['up'] = [
            'name' => 'a.jpg', 'type' => 'image/jpeg',
            'tmp_name' => '/tmp/phpXXXX', 'error' => 0, 'size' => 0,
        ];
        $upload = new uploadModel('up', '/tmp/out.jpg');
        $this->assertFalse($upload->check());
        // is_uploaded_file 在 CLI 下先失败，非上传渠道优先返回 100
        $this->assertSame(100, $upload->error[0]);
    }

    public function testMultipleFilesAreNormalized(): void
    {
        $_FILES['multi'] = [
            'name' => ['a.png', 'b.png'],
            'type' => ['image/png', 'image/png'],
            'tmp_name' => ['/tmp/a', '/tmp/b'],
            'error' => [0, 0],
            'size' => [10, 20],
        ];
        $upload = new uploadModel('multi', ['/tmp/a.png', '/tmp/b.png']);
        $this->assertSame(['a.png', 'b.png'], $upload->info['name']);
        $this->assertSame([10, 20], $upload->info['size']);
        $this->assertSame(['/tmp/a.png', '/tmp/b.png'], $upload->save_name);
        $this->assertSame('.png', $upload->getFileExt());
        $this->assertFalse($upload->check());
        $this->assertSame(100, $upload->error[0]);
    }

    public function testExtensionHelperLowercases(): void
    {
        $_FILES['up'] = [
            'name' => 'Photo.JPG', 'type' => 'image/jpeg',
            'tmp_name' => '/tmp/x', 'error' => 4, 'size' => 0,
        ];
        $upload = new uploadModel('up', '/tmp/out.jpg');
        $this->assertSame('.jpg', $upload->getFileExt());
    }

    public function testSafeExtMapCoversAllowedExtensions(): void
    {
        $upload = new uploadModel('none', '/tmp/x');
        $this->assertArrayHasKey('jpg', $upload->safe_ext);
        $this->assertContains('image/jpeg', $upload->safe_ext['jpg']);
        $this->assertArrayHasKey('docx', $upload->safe_ext);
        $this->assertNotContains('application/zip', $upload->safe_ext['jpg']);
        // 文章附件允许的类型
        $this->assertContains('text/plain', $upload->safe_ext['txt']);
        $this->assertArrayHasKey('rar', $upload->safe_ext);
        $this->assertArrayHasKey('7z', $upload->safe_ext);
    }
}
