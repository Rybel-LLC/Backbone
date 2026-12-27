<?php

namespace Rybel\backbone;

class PageMetrics
{
    private static $requestInstance;

    private $appName;
    private $type;
    private $page;
    private $method;
    private $startedAt;
    private $authenticated = false;
    private $blocked = false;
    private $debugCookie;
    private $logger;
    private $finished = false;

    /**
     * @param PageMetricsLogger|null $logger
     */
    public function __construct(array $config, string $type, $requestUri = null, $logger = null)
    {
        if ($logger !== null && !($logger instanceof PageMetricsLogger)) {
            throw new \InvalidArgumentException('Page metrics logger must extend PageMetricsLogger.');
        }

        if (!in_array($type, [LogStream::console, LogStream::api, LogStream::cron], true)) {
            throw new \InvalidArgumentException('Page metrics type must be console, api, or cron.');
        }

        if (empty($config['appName'])) {
            throw new \InvalidArgumentException('Page metrics require an appName configuration value.');
        }

        $this->appName = $config['appName'];
        $this->type = $type;
        $this->page = self::normalizePagePath($requestUri);
        $this->method = self::normalizeRequestMethod();
        $this->startedAt = isset($_SERVER['REQUEST_TIME_FLOAT']) && is_numeric($_SERVER['REQUEST_TIME_FLOAT'])
            ? (float) $_SERVER['REQUEST_TIME_FLOAT']
            : microtime(true);
        $this->debugCookie = isset($_COOKIE['debug']) && $_COOKIE['debug'] === 'true';
        $this->logger = $logger === null ? self::createLogger($config) : $logger;

        register_shutdown_function([$this, 'finish']);
    }

    public static function forRequest(array $config, string $type, $requestUri = null, $logger = null)
    {
        if (self::$requestInstance !== null) {
            if (self::$requestInstance->type !== $type) {
                throw new \LogicException('Page metrics were already started with a different request type.');
            }

            return self::$requestInstance;
        }

        self::$requestInstance = new self($config, $type, $requestUri, $logger);
        return self::$requestInstance;
    }

    public static function createLogger(array $config, $cloudWatchClient = null)
    {
        if (empty($config['appName'])) {
            throw new \InvalidArgumentException('Page metrics require an appName configuration value.');
        }

        $local = isset($config['metricsLocal'])
            ? (bool) $config['metricsLocal']
            : (!empty($config['logLocal']));

        if ($local) {
            return new LocalPageMetricsLogger();
        }

        $awsConfig = isset($config['aws']) ? $config['aws'] : [
            'region' => 'us-east-1',
            'version' => 'latest'
        ];

        return new CWPageMetricsLogger($config['appName'], $awsConfig, $cloudWatchClient);
    }

    public function setAuthenticated(bool $authenticated)
    {
        $this->authenticated = $authenticated;
    }

    public function markBlocked()
    {
        $this->blocked = true;
    }

    public function finish()
    {
        if ($this->finished) {
            return;
        }

        $this->finished = true;
        if ($this->logger === null) {
            return;
        }

        $metrics = [
            'application' => $this->appName,
            'page' => $this->page,
            'type' => $this->type,
            'authenticated' => $this->authenticated,
            'blocked' => $this->blocked,
            'debugCookie' => $this->debugCookie,
            'durationMs' => max(0, round((microtime(true) - $this->startedAt) * 1000, 2)),
            'method' => $this->method,
            'statusClass' => self::responseStatusClass()
        ];

        try {
            $this->logger->publish($metrics);
        } catch (\Exception $e) {
            error_log('Unable to publish page metrics: ' . $e->getMessage());
        }
    }

    private static function normalizePagePath($requestUri)
    {
        if (!is_string($requestUri) || $requestUri === '') {
            if (isset($_SERVER['REQUEST_URI'])) {
                $requestUri = $_SERVER['REQUEST_URI'];
            } elseif (isset($_SERVER['SCRIPT_NAME'])) {
                $requestUri = $_SERVER['SCRIPT_NAME'];
            } else {
                $requestUri = '/unknown';
            }
        }

        $path = parse_url($requestUri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        $path = preg_replace('#/+#', '/', $path);
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }

        return substr($path, 0, 255);
    }

    private static function normalizeRequestMethod()
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || !is_string($_SERVER['REQUEST_METHOD'])) {
            return PHP_SAPI === 'cli' ? 'CLI' : 'UNKNOWN';
        }

        $method = strtoupper($_SERVER['REQUEST_METHOD']);
        $knownMethods = ['GET', 'HEAD', 'POST', 'PUT', 'DELETE', 'CONNECT', 'OPTIONS', 'TRACE', 'PATCH'];

        return in_array($method, $knownMethods, true) ? $method : 'OTHER';
    }

    private static function responseStatusClass()
    {
        $statusCode = http_response_code();
        if (!is_int($statusCode) || $statusCode < 100 || $statusCode > 599) {
            return 'UNKNOWN';
        }

        return floor($statusCode / 100) . 'xx';
    }
}
