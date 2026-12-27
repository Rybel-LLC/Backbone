<?php

require_once __DIR__ . '/../src/LogStream.php';
require_once __DIR__ . '/../src/LogVal.php';
require_once __DIR__ . '/../src/LogHelper.php';
require_once __DIR__ . '/../src/PageMetricsLogger.php';
require_once __DIR__ . '/../src/LocalPageMetricsLogger.php';
require_once __DIR__ . '/../src/CWPageMetricsLogger.php';
require_once __DIR__ . '/../src/PageMetrics.php';
require_once __DIR__ . '/../src/LocalLogHelper.php';
require_once __DIR__ . '/../src/Helper.php';

use Rybel\backbone\CWPageMetricsLogger;
use Rybel\backbone\Helper;
use Rybel\backbone\LocalPageMetricsLogger;
use Rybel\backbone\LocalLogHelper;
use Rybel\backbone\LogStream;
use Rybel\backbone\PageMetrics;
use Rybel\backbone\PageMetricsLogger;

class CapturingPageMetricsLogger extends PageMetricsLogger
{
    public $metrics = [];

    public function publish(array $metrics)
    {
        $this->metrics[] = $metrics;
    }
}

class CapturingCloudWatchClient
{
    public $requests = [];

    public function putMetricData(array $request)
    {
        $this->requests[] = $request;
    }
}

class TestPDO extends PDO
{
    public function __construct()
    {
    }
}

function assertSameValue($expected, $actual, $message)
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

$_COOKIE['debug'] = 'true';
$logger = new CapturingPageMetricsLogger();
$pageMetrics = new PageMetrics(
    ['appName' => 'TestApp'],
    LogStream::console,
    '/public//dashboard.php?private=value',
    $logger
);
$pageMetrics->setAuthenticated(true);
$pageMetrics->markBlocked();
$pageMetrics->finish();
$pageMetrics->finish();

assertSameValue(1, count($logger->metrics), 'A request should be recorded exactly once.');
assertSameValue('/public/dashboard.php', $logger->metrics[0]['page'], 'The page path should be normalized and omit its query string.');
assertSameValue(LogStream::console, $logger->metrics[0]['type'], 'The request type should be recorded.');
assertSameValue(true, $logger->metrics[0]['authenticated'], 'The authenticated state should be recorded.');
assertSameValue(true, $logger->metrics[0]['blocked'], 'The blocked state should be recorded.');
assertSameValue(true, $logger->metrics[0]['debugCookie'], 'The DEBUG cookie state should be recorded.');
assertSameValue(true, is_numeric($logger->metrics[0]['durationMs']), 'The duration should be numeric.');

unset($_COOKIE['debug']);
foreach ([LogStream::api, LogStream::cron] as $type) {
    $anonymousLogger = new CapturingPageMetricsLogger();
    $anonymousMetrics = new PageMetrics(
        ['appName' => 'TestApp'],
        $type,
        '/jobs/run.php?token=private',
        $anonymousLogger
    );
    $anonymousMetrics->finish();

    assertSameValue($type, $anonymousLogger->metrics[0]['type'], 'API and cron types should be accepted and recorded.');
    assertSameValue(false, $anonymousLogger->metrics[0]['authenticated'], 'Unauthenticated requests should be recorded as unauthenticated.');
    assertSameValue(false, $anonymousLogger->metrics[0]['blocked'], 'Requests should not be blocked unless the app marks them blocked.');
    assertSameValue(false, $anonymousLogger->metrics[0]['debugCookie'], 'The absent DEBUG cookie should be recorded as unset.');
}

$cloudWatchClient = new CapturingCloudWatchClient();
$cloudWatchLogger = PageMetrics::createLogger(
    ['appName' => 'TestApp', 'aws' => []],
    $cloudWatchClient
);
assertSameValue(true, $cloudWatchLogger instanceof CWPageMetricsLogger, 'CloudWatch mode should select the CloudWatch emitter.');
$cloudWatchLogger->publish($logger->metrics[0]);

assertSameValue(1, count($cloudWatchClient->requests), 'One CloudWatch request should be sent per page load.');
assertSameValue('Rybel/Backbone/PageLoads', $cloudWatchClient->requests[0]['Namespace'], 'The expected CloudWatch namespace should be used.');
assertSameValue(2, count($cloudWatchClient->requests[0]['MetricData']), 'Count and duration metrics should be sent together.');
assertSameValue('PageLoadCount', $cloudWatchClient->requests[0]['MetricData'][0]['MetricName'], 'A page load count metric should be sent.');
assertSameValue('PageLoadDuration', $cloudWatchClient->requests[0]['MetricData'][1]['MetricName'], 'A page duration metric should be sent.');
$dimensions = [];
foreach ($cloudWatchClient->requests[0]['MetricData'][0]['Dimensions'] as $dimension) {
    $dimensions[$dimension['Name']] = $dimension['Value'];
}
assertSameValue('/public/dashboard.php', $dimensions['Page'], 'The normalized page should be a metric dimension.');
assertSameValue('console', $dimensions['Type'], 'The request type should be a metric dimension.');
assertSameValue('true', $dimensions['Authenticated'], 'The authenticated state should be a metric dimension.');
assertSameValue('true', $dimensions['Blocked'], 'The blocked state should be a metric dimension.');
assertSameValue('true', $dimensions['DebugCookie'], 'The DEBUG cookie state should be a metric dimension.');

$localLogger = PageMetrics::createLogger(['appName' => 'TestApp', 'logLocal' => true]);
assertSameValue(true, $localLogger instanceof LocalPageMetricsLogger, 'The existing logLocal switch should select local metrics.');
$metricsLocalLogger = PageMetrics::createLogger(['appName' => 'TestApp', 'metricsLocal' => true]);
assertSameValue(true, $metricsLocalLogger instanceof LocalPageMetricsLogger, 'metricsLocal should select local metrics independently.');
$overriddenCloudLogger = PageMetrics::createLogger(
    ['appName' => 'TestApp', 'logLocal' => true, 'metricsLocal' => false, 'aws' => []],
    $cloudWatchClient
);
assertSameValue(true, $overriddenCloudLogger instanceof CWPageMetricsLogger, 'metricsLocal should override logLocal when configured.');
assertSameValue(false, strpos(json_encode($logger->metrics[0]), 'private=value') !== false, 'Query-string values should not be included in metrics.');

$errorLog = ini_get('error_log');
ini_set('error_log', '/dev/null');
$helperConfig = [
    'dbo' => new TestPDO(),
    'appName' => 'TestApp',
    'type' => LogStream::api,
    'logLocal' => true
];
$firstHelper = new Helper($helperConfig);
$secondHelper = new Helper($helperConfig);
assertSameValue(true, $firstHelper->getLogger() instanceof LocalLogHelper, 'Helper should keep its existing local logger selection.');
assertSameValue(true, $firstHelper->getPageMetrics() === $secondHelper->getPageMetrics(), 'Helpers in one request should share the same metrics recorder.');
$firstHelper->getPageMetrics()->finish();
ini_set('error_log', $errorLog);

echo "PageMetrics tests passed.\n";
