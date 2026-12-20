<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla\Run;

use Exponential\MultiKernel\Run\RunContext;
use Exponential\MultiKernel\Run\RunProviderInterface;
use Exponential\MultiKernel\Run\RunSpec;

/**
 * Joomla's console (cli/joomla.php) for `exponential:kernel:run`, with the pool's PHP and user.
 * Installing or updating extensions and core from the console is refused: releases come through
 * kernel:add with a checked SHA-256.
 */
final class JoomlaRunProvider implements RunProviderInterface
{
    /**
     * @var mixed[]
     */
    private const REFUSED = ['core:update', 'extension:install', 'extension:remove', 'update:joomla:remove-old-files'];

    public function supports(string $kernel): bool
    {
        return 'joomla' === $kernel;
    }

    public function cronArguments(): array
    {
        return ['scheduler:run', '--all'];
    }

    public function refuse(array $args): ?string
    {
        foreach ($args as $a) {
            if (strncmp($a, '-', strlen('-')) === 0) {
                continue;
            }

            return \in_array($a, self::REFUSED, true) ? sprintf('"joomla %s" changes code outside kernel:add and is refused.', $a) : null;
        }

        return null;
    }

    public function spec(RunContext $context): RunSpec
    {
        $root = rtrim((string) ($context->instance['root'] ?? ''), '/');
        if (!is_file($root . '/cli/joomla.php')) {
            throw new \RuntimeException(sprintf('%s/cli/joomla.php is missing.', $root));
        }

        return new RunSpec(array_merge([$root . '/cli/joomla.php'], $context->args), $root);
    }
}
