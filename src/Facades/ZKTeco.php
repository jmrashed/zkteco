<?php

namespace Jmrashed\Zkteco\Facades;

use Illuminate\Support\Facades\Facade;
use Jmrashed\Zkteco\Lib\ZKTeco as ZKTecoClient;

/**
 * Facade for the configured device. The same client is reused until the facade is cleared.
 *
 * @method static bool connect()
 * @method static bool disconnect()
 * @method static array getUser()
 * @method static array getAttendance()
 *
 * @see ZKTecoClient
 */
class ZKTeco extends Facade
{
    protected static function getFacadeAccessor()
    {
        return ZKTecoClient::class;
    }
}
