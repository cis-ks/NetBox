<?php

namespace Cis\NetBox\Interfaces;

interface HandlesTimeout
{
    public function getTimeout(): int;
    public function setTimeout(int $timeout): void;
}
