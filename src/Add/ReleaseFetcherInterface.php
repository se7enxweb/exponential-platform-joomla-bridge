<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla\Add;

/** Fetches a release archive to a local file; tests use a fake. */
interface ReleaseFetcherInterface
{
    /** @throws \RuntimeException */
    public function fetch(string $url, string $target): void;
}
