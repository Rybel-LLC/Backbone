<?php

namespace Rybel\backbone;

class LocalPageMetricsLogger extends PageMetricsLogger
{
    public function publish(array $metrics)
    {
        $json = json_encode($metrics);
        if ($json === false) {
            throw new \RuntimeException('Unable to encode page metrics: ' . json_last_error_msg());
        }

        error_log('Page metrics: ' . $json);
    }
}
