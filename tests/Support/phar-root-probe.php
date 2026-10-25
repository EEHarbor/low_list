<?php

namespace LowListTests;

final class PharRootProbe
{
    /**
     * Exercise real extraction entrypoints against owned link and file boundaries.
     *
     * @param string $root Repository root.
     * @param string $case Entrypoint and blocked extraction component.
     * @return void
     */
    public static function run($root, $case)
    {
        $owned = sys_get_temp_dir() . '/low-list-root-' . bin2hex(random_bytes(8));
        $temporary = $owned . '/temporary';
        $outside = $owned . '/outside';
        mkdir($temporary, 0700, true);
        mkdir($outside, 0700);
        $container = $temporary . '/pharextract';
        $destination = $container . '/low_list';
        $shape = substr($case, strpos($case, '-') + 1);
        $preserved = $shape === 'container-link' ? $outside . '/low_list' : $outside;
        if ($preserved !== $outside) {
            mkdir($preserved, 0700);
        }
        file_put_contents($preserved . '/.hidden-sentinel', 'preserve-hidden');
        file_put_contents($preserved . '/visible-sentinel', 'preserve-visible');
        if (strpos($shape, 'root-') === 0) {
            mkdir($container, 0700);
            if ($shape === 'root-link') {
                symlink($preserved, $destination);
            } else {
                file_put_contents($destination, 'preserve-blocking-file');
            }
        } else {
            if ($shape === 'container-link') {
                symlink($outside, $container);
            } else {
                file_put_contents($container, 'preserve-blocking-file');
            }
        }
        $original = getcwd();
        $level = ob_get_level();
        $returned = false;
        ob_start();
        register_shutdown_function(static function () use ($owned, $container, $destination, $preserved, $original, $level, &$returned) {
            $diagnostic = ob_get_contents();
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            chdir($original);
            $result = array('returned' => $returned, 'diagnostic' => $diagnostic,
                'hidden' => is_file($preserved . '/.hidden-sentinel') && file_get_contents($preserved . '/.hidden-sentinel') === 'preserve-hidden',
                'visible' => is_file($preserved . '/visible-sentinel') && file_get_contents($preserved . '/visible-sentinel') === 'preserve-visible',
                'blocking_file' => (is_file($container) ? file_get_contents($container) : (is_file($destination) ? file_get_contents($destination) : null)));
            self::remove($owned);
            $result['cleaned'] = !file_exists($owned);
            echo json_encode($result, JSON_THROW_ON_ERROR);
        });
        define('PATH_THIRD', $root . '/');
        putenv('TMPDIR=' . $temporary);
        if (strpos($case, 'fallback-') === 0) {
            stream_wrapper_unregister('phar');
            require $root . '/low_list/autoload.php';
            class_exists('LowList\\FluxCapacitor\\Conduit\\StaticCache');
        } else {
            require $root . '/low_list/low_list.phar';
            \Extract_low_list::go(true);
        }
        $returned = true;
    }

    /**
     * Remove only this child-owned layout without traversing symlinks.
     *
     * @param string $path
     * @return void
     */
    private static function remove($path)
    {
        if (is_link($path) || !is_dir($path)) {
            unlink($path);
            return;
        }
        foreach (scandir($path) as $name) {
            if ($name !== '.' && $name !== '..') {
                self::remove($path . '/' . $name);
            }
        }
        rmdir($path);
    }
}
