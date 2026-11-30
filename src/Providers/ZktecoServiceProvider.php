<?php

namespace Jmrashed\Zkteco\Providers;

use Illuminate\Support\ServiceProvider;
use Jmrashed\Zkteco\Lib\Webhook\WebhookDispatcher;
use Jmrashed\Zkteco\Lib\ZKTeco;

/**
 * Laravel integration: config file and a ZKTeco binding built from it.
 */
class ZktecoServiceProvider extends ServiceProvider
{
  private const CONFIG = __DIR__ . '/../../config/zkteco.php';

  /**
   * Bootstrap any application services.
   *
   * @return void
   */
  public function boot()
  {
    if ($this->app->runningInConsole()) {
      $this->publishes([self::CONFIG => $this->app->configPath('zkteco.php')], 'zkteco-config');
    }
  }

  /**
   * Register services.
   *
   * Each resolve returns a new client, so long-running workers never share a socket.
   * The AdmsServer is not registered: build it yourself with your allowed serial numbers.
   *
   * @return void
   */
  public function register()
  {
    $this->mergeConfigFrom(self::CONFIG, 'zkteco');

    $this->app->bind(ZKTeco::class, function ($app) {
      $config = $app['config']->get('zkteco');

      $zk = new ZKTeco(
        (string) $config['ip'],
        (int) $config['port'],
        (int) $config['comm_key'],
        (string) $config['protocol'],
        (float) $config['timeout']
      );

      if (!empty($config['webhook']['url'])) {
        $zk->setWebhookDispatcher((new WebhookDispatcher())->addEndpoint(
          $config['webhook']['url'],
          $config['webhook']['secret'] ?? null,
          $config['webhook']['events'] ?? ['*']
        ));
      }

      return $zk;
    });
  }
}
