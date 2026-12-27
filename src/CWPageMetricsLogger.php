<?php

namespace Rybel\backbone;

use Aws\CloudWatch\CloudWatchClient;

class CWPageMetricsLogger extends PageMetricsLogger
{
    private $client;
    private $appName;

    public function __construct(string $appName, array $awsConfig, $client = null)
    {
        if ($client !== null && !is_callable([$client, 'putMetricData'])) {
            throw new \InvalidArgumentException('CloudWatch metrics client must support putMetricData().');
        }

        $this->appName = $appName;
        $this->client = $client === null ? new CloudWatchClient($awsConfig) : $client;
    }

    public function publish(array $metrics)
    {
        $dimensions = [
            ['Name' => 'Application', 'Value' => $this->appName],
            ['Name' => 'Page', 'Value' => $metrics['page']],
            ['Name' => 'Type', 'Value' => $metrics['type']],
            ['Name' => 'Authenticated', 'Value' => $metrics['authenticated'] ? 'true' : 'false'],
            ['Name' => 'Blocked', 'Value' => $metrics['blocked'] ? 'true' : 'false'],
            ['Name' => 'DebugCookie', 'Value' => $metrics['debugCookie'] ? 'true' : 'false']
        ];

        $this->client->putMetricData([
            'Namespace' => 'Rybel/Backbone/PageLoads',
            'MetricData' => [
                [
                    'MetricName' => 'PageLoadCount',
                    'Dimensions' => $dimensions,
                    'Value' => 1,
                    'Unit' => 'Count'
                ],
                [
                    'MetricName' => 'PageLoadDuration',
                    'Dimensions' => $dimensions,
                    'Value' => $metrics['durationMs'],
                    'Unit' => 'Milliseconds'
                ]
            ]
        ]);
    }
}
