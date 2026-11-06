<?php

namespace LowListTests;

class PharStubTest extends TestCase
{
    /**
     * Leave classes outside the exact foundation namespace to their own autoloaders.
     *
     * @dataProvider unrelatedClasses
     * @param string $class
     * @return void
     */
    public function testLooseAutoloadNamespaceBoundary($class): void
    {
        $loaders = array_filter(spl_autoload_functions(), static function ($loader) {
            return $loader instanceof \Closure
                && (new \ReflectionFunction($loader))->getFileName() === PATH_THIRD . 'low_list/autoload.php';
        });
        $this->assertCount(1, $loaders);

        $this->assertNull(reset($loaders)($class));
        $this->assertFalse(class_exists($class, false));
    }

    /**
     * Supply other vendors and sibling namespaces with a shared class-name prefix.
     *
     * @return array
     */
    public static function unrelatedClasses(): array
    {
        return array(
            array('OtherVendor\\Missing'),
            array('LowList\\Other\\Missing'),
            array('LowList\\FluxCapacitorOther\\Missing'),
        );
    }
}
