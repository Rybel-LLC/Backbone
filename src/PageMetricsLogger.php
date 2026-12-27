<?php

namespace Rybel\backbone;

abstract class PageMetricsLogger
{
    abstract public function publish(array $metrics);
}
