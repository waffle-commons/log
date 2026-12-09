<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Log;

use PHPUnit\Framework\TestCase as BaseTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

abstract class AbstractTestCase extends BaseTestCase
{
    private const string SOURCE_NAMESPACE = 'Waffle\\Commons\\Log\\';

    /**
     * Every class-like declared under src/, mapped through the PSR-4 root.
     *
     * @return list<ReflectionClass<object>>
     */
    protected static function sourceClasses(): array
    {
        $root = dirname(__DIR__, 2) . '/src';
        $classes = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $root,
            RecursiveDirectoryIterator::SKIP_DOTS,
        ));
        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($root) + 1, -4);
            $name = self::SOURCE_NAMESPACE . str_replace('/', '\\', $relative);
            static::assertTrue(
                class_exists($name) || interface_exists($name) || trait_exists($name) || enum_exists($name),
                $name,
            );
            $classes[] = new ReflectionClass($name);
        }

        static::assertNotEmpty($classes);

        return $classes;
    }
}
