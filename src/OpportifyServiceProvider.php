<?php

namespace Opportify\Laravel;

use Closure;
use Composer\InstalledVersions;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Validator;
use Illuminate\View\Compilers\BladeCompiler;
use Opportify\Laravel\BrowserSignals\BrowserSignals;
use Opportify\Laravel\FraudProtection\FraudProtection;
use Opportify\Laravel\Http\Middleware\CheckSubmission;
use Opportify\Laravel\Insights\EmailInsights;
use Opportify\Laravel\Insights\IpInsights;
use Opportify\Laravel\Rules\OpportifyEmail;
use Opportify\Laravel\Rules\OpportifyFraud;
use WeakMap;

class OpportifyServiceProvider extends ServiceProvider
{
    public const MIDDLEWARE_ALIAS = 'opportify.check';

    /** @var WeakMap<Validator, array<string, string>>|null Messages of failed string rules, per validator. */
    private static ?WeakMap $messages = null;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/opportify.php', 'opportify');

        // Scoped, not singletons: Octane and queue workers get fresh
        // instances for every request and job.
        $this->app->scoped(FraudProtection::class, fn (Application $app): FraudProtection => new FraudProtection(
            $app->make('config'),
            $app->make('events'),
            $app->make(\Illuminate\Http\Client\Factory::class),
            $app->make('log'),
            $app->make('translator'),
        ));
        $this->app->scoped(EmailInsights::class, fn (Application $app): EmailInsights => new EmailInsights($app->make('config'), $app->make('cache')));
        $this->app->scoped(IpInsights::class, fn (Application $app): IpInsights => new IpInsights($app->make('config'), $app->make('cache')));
        $this->app->scoped(BrowserSignals::class, fn (Application $app): BrowserSignals => new BrowserSignals(
            $app->make('config'),
            $app->make('cache'),
            $app->make(\Illuminate\Http\Client\Factory::class),
            $app,
        ));
        $this->app->scoped(Opportify::class, fn (Application $app): Opportify => new Opportify($app));
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'opportify');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/opportify.php' => $this->app->configPath('opportify.php'),
            ], 'opportify-config');
            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/opportify'),
            ], 'opportify-lang');
        }

        $this->callAfterResolving('router', static function (Router $router): void {
            $router->aliasMiddleware(self::MIDDLEWARE_ALIAS, CheckSubmission::class);
        });

        $this->callAfterResolving('validator', static function (ValidationFactory $factory): void {
            self::registerStringRule($factory, 'opportify_fraud', static function (array $parameters): OpportifyFraud {
                $mode = strtolower(trim((string) ($parameters[1] ?? '')));

                return new OpportifyFraud((string) ($parameters[0] ?? 'registration'), $mode === '' ? null : $mode === 'block');
            });
            self::registerStringRule($factory, 'opportify_email', static fn (): OpportifyEmail => new OpportifyEmail());
        });

        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $blade): void {
            $blade->componentNamespace('Opportify\\Laravel\\View\\Components', 'opportify');
            $blade->directive('opportifyBrowserSignals', static fn (string $expression): string => '<?php echo app(\\'.BrowserSignals::class.'::class)->scriptTag('.($expression === '' ? 'null' : $expression).'); ?>');
        });
    }

    /**
     * Registers a string alias for a rule object. The rule's own message is
     * used unless the application defines a custom message for the rule.
     *
     * @param  Closure(array<int, string>): ValidationRule  $make
     */
    private static function registerStringRule(ValidationFactory $factory, string $name, Closure $make): void
    {
        $factory->extend($name, static function (string $attribute, mixed $value, array $parameters, Validator $validator) use ($make): bool {
            $rule = $make($parameters);
            if ($rule instanceof DataAwareRule) {
                $rule->setData($validator->getData());
            }

            $message = null;
            $rule->validate($attribute, $value, static function (string $failure) use (&$message): PotentiallyTranslatedString {
                $message = $failure;

                return new PotentiallyTranslatedString($failure, app('translator'));
            });

            if ($message !== null) {
                self::$messages ??= new WeakMap();
                $stored = self::$messages[$validator] ?? [];
                $stored[$attribute] = $message;
                self::$messages[$validator] = $stored;
            }

            return $message === null;
        });

        $factory->replacer($name, static function (string $message, string $attribute, string $rule, array $parameters, Validator $validator) use ($name): string {
            if ($message !== 'validation.'.$name) {
                return $message;
            }

            return self::$messages[$validator][$attribute] ?? $message;
        });
    }

    /**
     * The installed package version, for the API User-Agent.
     */
    public static function version(): string
    {
        return InstalledVersions::isInstalled('opportify/laravel')
            ? (InstalledVersions::getPrettyVersion('opportify/laravel') ?? 'dev')
            : 'dev';
    }
}
