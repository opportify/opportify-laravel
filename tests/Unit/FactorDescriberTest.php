<?php

namespace Opportify\Laravel\Tests\Unit;

use Opportify\Laravel\Support\FactorDescriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FactorDescriberTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function codes(): array
    {
        return [
            'bare code' => ['disposable-domain', 'Email uses a disposable address provider'],
            'namespaced email code' => ['email:disposable-domain', 'Email uses a disposable address provider'],
            'namespaced session code' => ['session:automation-tools', 'Browser automation tools were detected'],
            'namespaced request code' => ['request:tool-user-agent', 'Request was made by a script or command-line tool'],
            'email format code' => ['email:suspicious-format', 'Email address format looks suspicious'],
            'unknown namespaced code' => ['session:brand-new-signal', 'Brand new signal'],
            'unknown bare code' => ['brand_new-signal', 'Brand new signal'],
            'surrounding whitespace' => ['  email:free-provider ', 'Email uses a free provider'],
        ];
    }

    #[DataProvider('codes')]
    public function test_describes_codes(string $code, string $expected): void
    {
        $this->assertSame($expected, FactorDescriber::describe($code));
    }

    public function test_describe_all_keeps_order(): void
    {
        $this->assertSame(
            ['Browser automation tools were detected', 'Email uses a free provider'],
            FactorDescriber::describeAll(['session:automation-tools', 'email:free-provider']),
        );
    }
}
