<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla\Add;

final class HttpReleaseFetcher implements ReleaseFetcherInterface
{
    public function fetch(string $url, string $target): void
    {
        if (0 !== strncmp($url, 'https://', strlen('https://'))) {
            throw new \RuntimeException('Releases are fetched over https only.');
        }
        $in = @fopen($url, 'r', false, stream_context_create(['http' => ['timeout' => 120, 'follow_location' => 1, 'user_agent' => 'exponential-multi-kernel']]));
        if (false === $in) {
            throw new \RuntimeException(sprintf('Cannot download %s.', $url));
        }
        $out = fopen($target, 'w');
        if (false === $out) {
            fclose($in);
            throw new \RuntimeException(sprintf('Cannot write %s.', $target));
        }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
    }
}
