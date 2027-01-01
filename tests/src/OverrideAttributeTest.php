<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Log;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use ReflectionClass;
use ReflectionMethod;

#[CoversNothing]
final class OverrideAttributeTest extends AbstractTestCase
{
    public function testEveryMethodThatOverridesOrImplementsCarriesTheOverrideAttribute(): void
    {
        $missing = [];
        foreach (self::sourceClasses() as $class) {
            foreach ($class->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $class->getName()) {
                    continue;
                }

                if (!self::overridesSomething($class, $method) || $method->getAttributes(Override::class) !== []) {
                    continue;
                }

                $missing[] = $class->getName() . '::' . $method->getName();
            }
        }

        static::assertSame([], $missing);
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private static function overridesSomething(ReflectionClass $class, ReflectionMethod $method): bool
    {
        $name = $method->getName();
        $parent = $class->getParentClass();
        if (
            $parent instanceof ReflectionClass
            && $parent->hasMethod($name)
            && !$parent->getMethod($name)->isPrivate()
        ) {
            return true;
        }

        foreach ($class->getInterfaces() as $interface) {
            if ($interface->hasMethod($name)) {
                return true;
            }
        }

        return false;
    }
}
