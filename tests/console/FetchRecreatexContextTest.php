<?php

namespace Tests\Console;

use App\Console\Commands\FetchRecreatex;
use App\Models\Service;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks the Context that FetchRecreatex sends with every SOAP call.
 *
 * Runs without a database: the SOAP client is replaced by a fake that records
 * the parameters of each call.
 */
class FetchRecreatexContextTest extends TestCase
{
    private const SHOP_ID = '11111111-2222-3333-4444-555555555555';

    /**
     * @var object
     */
    private $client;

    protected function tearDown(): void
    {
        putenv('SHOP_ID');
        putenv('RECREATEX_PASSWORD');
        putenv('SPORTS_UUIDS');

        parent::tearDown();
    }

    public static function soapCalls(): array
    {
        return [
            'FindInfrastructureOpenings' => ['FindInfrastructureOpenings', 'getOpeninghoursList', [2026]],
            'FindReservations' => ['FindReservations', 'getReservationsForMonth', ['activity-uuid', 2026, 1]],
        ];
    }

    #[DataProvider('soapCalls')]
    public function testPasswordIsSentInContext(string $operation, string $method, array $arguments): void
    {
        $command = $this->createCommand('secret');

        $this->invoke($command, $method, $arguments);

        $this->assertSame(
            ['ShopId' => self::SHOP_ID, 'Password' => 'secret'],
            $this->client->calls[$operation]['Context']
        );
    }

    #[DataProvider('soapCalls')]
    public function testPasswordIsOmittedWhenNotSet(string $operation, string $method, array $arguments): void
    {
        $command = $this->createCommand(null);

        $this->invoke($command, $method, $arguments);

        $this->assertSame(['ShopId' => self::SHOP_ID], $this->client->calls[$operation]['Context']);
    }

    private function createCommand(?string $password): FetchRecreatex
    {
        putenv('SHOP_ID=' . self::SHOP_ID);
        putenv('SPORTS_UUIDS=activity-uuid');
        putenv($password === null ? 'RECREATEX_PASSWORD' : 'RECREATEX_PASSWORD=' . $password);

        $this->client = new class {
            public array $calls = [];

            public function __call(string $name, array $arguments)
            {
                $this->calls[$name] = $arguments[0];

                // An empty result, like RECREATEX returns when nothing is found.
                return (object) ['Reservations' => null];
            }
        };

        $command = $this->getMockBuilder(FetchRecreatex::class)
            ->onlyMethods(['getClient'])
            ->getMock();
        $command->method('getClient')->willReturn($this->client);

        $service = new Service();
        $service->identifier = 'infrastructure-id';
        $service->label = 'Test service';
        $property = new \ReflectionProperty(FetchRecreatex::class, 'activeServiceRecord');
        $property->setValue($command, $service);

        return $command;
    }

    private function invoke(FetchRecreatex $command, string $method, array $arguments)
    {
        return (new \ReflectionMethod(FetchRecreatex::class, $method))->invokeArgs($command, $arguments);
    }
}
