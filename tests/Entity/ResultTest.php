<?php

namespace App\Tests\Entity;

use App\Entity\{Result, User};
use DateTime;
use Faker\Factory as FakerFactoryAlias;
use Faker\Generator as FakerGeneratorAlias;
use PHPUnit\Framework\Attributes\{CoversClass, Group};
use PHPUnit\Framework\TestCase;

#[Group('entities')]
#[CoversClass(Result::class)]
class ResultTest extends TestCase
{
    protected static Result $result;

    private static FakerGeneratorAlias $faker;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     */
    public static function setUpBeforeClass(): void
    {
        self::$result = new Result();
        self::$faker = FakerFactoryAlias::create('es_ES');
    }

    /**
     * Implement testConstructor().
     *
     * @return void
     */
    public function testConstructor(): void
    {
        // Constructor por defecto
        $defaultResult = new Result();
        self::assertSame(0, $defaultResult->getId());
        self::assertSame(0, $defaultResult->getResult());
        self::assertInstanceOf(DateTime::class, $defaultResult->getTime());

        // Constructor con argumentos explícitos
        $value = self::$faker->numberBetween(0, 10000);
        $user = new User(self::$faker->email(), self::$faker->password());
        $time = self::$faker->dateTime();
        $result = new Result($value, $user, $time);

        self::assertSame(0, $result->getId());
        self::assertSame($value, $result->getResult());
        self::assertSame($user, $result->getUser());
        self::assertSame($time, $result->getTime());
    }

    /**
     * Implement testGetId().
     *
     * @return void
     */
    public function testGetId(): void
    {
        self::assertSame(0, self::$result->getId());
    }

    /**
     * Implement testGetSetResult().
     *
     * @return void
     */
    public function testGetSetResult(): void
    {
        $value = self::$faker->numberBetween(0, 10000);
        self::$result->setResult($value);
        self::assertSame($value, self::$result->getResult());
    }

    /**
     * Implement testGetSetUser().
     *
     * @return void
     */
    public function testGetSetUser(): void
    {
        $user = new User(self::$faker->email(), self::$faker->password());
        self::$result->setUser($user);
        self::assertSame($user, self::$result->getUser());
    }

    /**
     * Implement testGetSetTime().
     *
     * @return void
     */
    public function testGetSetTime(): void
    {
        $time = self::$faker->dateTime();
        self::$result->setTime($time);
        self::assertSame($time, self::$result->getTime());
    }

    /**
     * Implement testJsonSerialize().
     *
     * @return void
     */
    public function testJsonSerialize(): void
    {
        $value = self::$faker->numberBetween(0, 10000);
        $user = new User(self::$faker->email(), self::$faker->password());
        $time = new DateTime('2026-12-17 18:00:00');
        $result = new Result($value, $user, $time);

        $serialized = $result->jsonSerialize();

        self::assertArrayHasKey('Id', $serialized);
        self::assertSame(0, $serialized['Id']);
        self::assertSame($value, $serialized[Result::RESULT_ATTR]);
        self::assertSame($user, $serialized[Result::USER_ATTR]);
        self::assertSame('2026-12-17 18:00:00', $serialized[Result::TIME_ATTR]);
    }
}
