<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function __construct(string $environment, bool $debug)
    {
        // Every date is created and stored in UTC (docs/DATABASE.md); Twig shows them in Tunis time.
        date_default_timezone_set('UTC');

        parent::__construct($environment, $debug);
    }
}
