<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla;

use Exponential\MultiKernel\DependencyInjection\ExponentialMultiKernelExtension;
use Exponential\MultiKernel\Joomla\Add\JoomlaAddSteps;
use Exponential\MultiKernel\Joomla\Run\JoomlaRunProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Joomla for the Multi-Kernel Bridge, proxy only. There is no in-process kernel: the bundle's proxy
 * factory serves Joomla instances. Installed only by `exponential:kernel:add joomla`.
 */
final class ExponentialJoomlaBridgeBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        $container->register(JoomlaAddSteps::class)->addTag(ExponentialMultiKernelExtension::ADD_STEP_TAG);
        $container->register(JoomlaRunProvider::class)->addTag(ExponentialMultiKernelExtension::RUN_TAG);
        $container->register(\Exponential\MultiKernel\Joomla\Remove\JoomlaRemoveSteps::class)->addTag(ExponentialMultiKernelExtension::REMOVE_STEP_TAG);
    }

    public function getPath(): string
    {
        return __DIR__;
    }
}
