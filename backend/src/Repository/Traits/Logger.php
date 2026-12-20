<?php

namespace Neucore\Repository\Traits;

use Psr\Log\LoggerInterface;

trait Logger
{
    private ?LoggerInterface $logger = null;

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }
}
