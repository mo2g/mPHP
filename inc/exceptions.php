<?php
/**
 * HTTP 响应异常（框架内置）
 *
 * 用异常表达「提前结束请求」的意图，替代散落各处的 exit / mPHP::_exit()。
 * 应用入口由 Application::handle() 统一捕获并输出响应。
 */

class HttpException extends RuntimeException
{
    /** @var int HTTP 状态码 */
    public $status;
    /** @var array 附加响应头 */
    public $headers;

    public function __construct($status = 500, $message = '', array $headers = array())
    {
        parent::__construct($message === '' ? 'HTTP ' . $status : $message);
        $this->status = $status;
        $this->headers = $headers;
    }
}

class NotFoundException extends HttpException
{
    public function __construct($message = '页面不存在')
    {
        parent::__construct(404, $message);
    }
}

class ForbiddenException extends HttpException
{
    public function __construct($message = '没有访问权限')
    {
        parent::__construct(403, $message);
    }
}

class BadRequestException extends HttpException
{
    public function __construct($message = '请求参数有误')
    {
        parent::__construct(400, $message);
    }
}

/**
 * 重定向：301 永久 / 302 临时
 */
class RedirectException extends RuntimeException
{
    /** @var string 目标地址 */
    public $url;
    /** @var int 301|302 */
    public $status;

    public function __construct($url, $status = 302)
    {
        parent::__construct('Redirect to ' . $url);
        $this->url = $url;
        $this->status = $status;
    }
}

/**
 * 正常终止：响应已输出完毕，无需再执行后续逻辑
 */
class StopException extends RuntimeException
{
    public function __construct($message = 'response finished')
    {
        parent::__construct($message);
    }
}
