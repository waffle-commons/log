<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Log;

use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class TypedConstantTest extends AbstractTestCase
{
    public function testEveryConstantDeclaredInSourceIsTyped(): void
    {
        $untyped = [];
        foreach (self::sourceClasses() as $class) {
            foreach ($class->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() !== $class->getName() || $constant->hasType()) {
                    continue;
                }

                $untyped[] = $class->getName() . '::' . $constant->getName();
            }
        }

        static::assertSame([], $untyped);
    }
}
