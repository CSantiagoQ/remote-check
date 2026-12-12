<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class SessionPolicy extends BaseConfig
{
    public int $adminIdleSeconds = 900;
    public int $idleSeconds = 1800;
}
