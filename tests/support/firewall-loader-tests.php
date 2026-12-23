<?php
/**
 * Family Market CMS - Firewall loader safety checks.
 * Runs against temporary loader/guard copies so live runtime files are untouched.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../includes/firewall.php';

function fwLoaderTestRun(string $cwd, string $includePath, string $autoPrepend, string $script): array
{
    $cmd = escapeshellarg(PHP_BINARY)
        . ' -d ' . escapeshellarg('include_path=' . $includePath)
        . ' -d ' . escapeshellarg('auto_prepend_file=' . $autoPrepend)
        . ' ' . escapeshellarg($script);
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    if (!is_resource($proc)) {
        return ['', 1];
    }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return [$out . $err, (int) $code];
}

function fwLoaderTestRunDirect(string $loader, string $observer): array
{
    $cmd = escapeshellarg(PHP_BINARY)
        . ' -d ' . escapeshellarg('auto_prepend_file=' . $observer)
        . ' ' . escapeshellarg($loader);
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) {
        return ['', 1];
    }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return [$out . $err, (int) $code];
}

function fwLoaderTestHasPhpError(string $out): bool
{
    return (bool) preg_match('/Fatal error|Parse error|Warning:|Notice:|Deprecated:|Failed opening required/i', $out);
}

function fwLoaderTestRemoveDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

function runFirewallLoaderTests(): void
{
    $htBlock = firewall_htaccess_block();
    check(
        'firewall htaccess loader guards missing runtime guard',
        str_contains($htBlock, "-f '%{DOCUMENT_ROOT}/.fm-cms-firewall-loader.php'")
            && !preg_match('/[A-Za-z]:[\\\\\/]/', $htBlock)
            && stripos($htBlock, 'xampp') === false
    );

    $uiBlock = firewall_userini_block();
    $hasInclude = preg_match('/include_path = "([^"]+)"/', $uiBlock, $incMatch) === 1;
    $hasPrepend = preg_match('/auto_prepend_file = "([^"]+)"/', $uiBlock, $prependMatch) === 1;
    $includePath = $hasInclude ? $incMatch[1] : '';
    $autoPrepend = $hasPrepend ? $prependMatch[1] : '';
    check(
        'firewall user.ini loader block has relative guard target',
        $hasInclude && $hasPrepend && $autoPrepend === 'fm-cms-loader.php'
            && !preg_match('/[A-Za-z]:[\\\\\/]/', $uiBlock)
    );
    if ($includePath === '' || $autoPrepend === '') {
        return;
    }

    $projectSrc = dirname(__DIR__, 2);
    $base = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-fw-loader-test-' . bin2hex(random_bytes(6));
    $project = $base . '/project';
    $firewall = $project . '/firewall';
    $admin = $project . '/admin';
    @mkdir($firewall, 0777, true);
    @mkdir($admin, 0777, true);

    $rootLoader = $project . '/fm-cms-loader.php';
    $fallbackLoader = $firewall . '/fm-cms-loader.php';
    $guard = $base . '/.fm-cms-firewall-loader.php';
    $engine = $firewall . '/firewall.php';
    $probe = $project . '/_fw_loader_probe.php';
    $adminProbe = $admin . '/_fw_loader_probe.php';
    $observer = $base . '/_fw_direct_observer.php';

    copy($projectSrc . '/fm-cms-loader.php', $rootLoader);
    copy($projectSrc . '/firewall/fm-cms-loader.php', $fallbackLoader);
    file_put_contents($probe, "<?php echo \"PROBE_OK\\n\";\n");
    file_put_contents($adminProbe, "<?php echo \"PROBE_OK\\n\";\n");
    file_put_contents($engine, "<?php echo \"ENGINE_LOADED\\n\";\n");

    $guardContent = "<?php\n"
        . "if (isset(\$_SERVER['SCRIPT_FILENAME']) && realpath((string) \$_SERVER['SCRIPT_FILENAME']) === __FILE__) {\n"
        . "    http_response_code(404);\n"
        . "    exit;\n"
        . "}\n"
        . '$fmcms_firewall_engine = ' . var_export(str_replace('\\', '/', $engine), true) . ";\n"
        . "if (is_file(\$fmcms_firewall_engine)) {\n"
        . "    require \$fmcms_firewall_engine;\n"
        . "}\n"
        . "return;\n";
    file_put_contents($guard, $guardContent);

    $observerContent = "<?php\n"
        . "register_shutdown_function(static function (): void {\n"
        . "    \$code = http_response_code();\n"
        . "    fwrite(STDOUT, \"HTTP_CODE=\" . (\$code === false ? 'none' : (string) \$code) . \"\\n\");\n"
        . "});\n";
    file_put_contents($observer, $observerContent);

    try {
        [$out, $code] = fwLoaderTestRun($project, $includePath, $autoPrepend, $probe);
        check(
            'firewall user.ini loader baseline loads engine',
            $code === 0 && str_contains($out, 'ENGINE_LOADED') && str_contains($out, 'PROBE_OK') && !fwLoaderTestHasPhpError($out),
            trim($out)
        );

        rename($guard, $guard . '.bak');
        [$out, $code] = fwLoaderTestRun($project, $includePath, $autoPrepend, $probe);
        check(
            'firewall user.ini loader handles missing runtime guard',
            $code === 0 && str_contains($out, 'PROBE_OK') && !str_contains($out, 'ENGINE_LOADED') && !fwLoaderTestHasPhpError($out),
            trim($out)
        );
        rename($guard . '.bak', $guard);

        rename($engine, $engine . '.bak');
        [$out, $code] = fwLoaderTestRun($project, $includePath, $autoPrepend, $probe);
        check(
            'firewall user.ini loader handles missing engine',
            $code === 0 && str_contains($out, 'PROBE_OK') && !str_contains($out, 'ENGINE_LOADED') && !fwLoaderTestHasPhpError($out),
            trim($out)
        );
        rename($engine . '.bak', $engine);

        rename($rootLoader, $rootLoader . '.bak');
        [$out, $code] = fwLoaderTestRun($project, $includePath, $autoPrepend, $probe);
        check(
            'firewall user.ini loader missing root copy uses fallback',
            $code === 0 && str_contains($out, 'ENGINE_LOADED') && str_contains($out, 'PROBE_OK') && !fwLoaderTestHasPhpError($out),
            trim($out)
        );
        [$out, $code] = fwLoaderTestRun($admin, $includePath, $autoPrepend, $adminProbe);
        check(
            'firewall user.ini loader fallback works from subfolder',
            $code === 0 && str_contains($out, 'ENGINE_LOADED') && str_contains($out, 'PROBE_OK') && !fwLoaderTestHasPhpError($out),
            trim($out)
        );
        rename($rootLoader . '.bak', $rootLoader);

        rename($fallbackLoader, $fallbackLoader . '.bak');
        [$out, $code] = fwLoaderTestRun($project, $includePath, $autoPrepend, $probe);
        check(
            'firewall user.ini loader missing fallback copy uses root',
            $code === 0 && str_contains($out, 'ENGINE_LOADED') && str_contains($out, 'PROBE_OK') && !fwLoaderTestHasPhpError($out),
            trim($out)
        );
        rename($fallbackLoader . '.bak', $fallbackLoader);

        [$directRoot, $directRootCode] = fwLoaderTestRunDirect($rootLoader, $observer);
        [$directFallback, $directFallbackCode] = fwLoaderTestRunDirect($fallbackLoader, $observer);
        check(
            'firewall loaders return 404 on direct access',
            $directRootCode === 0 && $directFallbackCode === 0
                && str_contains($directRoot, 'HTTP_CODE=404')
                && str_contains($directFallback, 'HTTP_CODE=404')
                && !str_contains($directRoot, 'ENGINE_LOADED')
                && !str_contains($directFallback, 'ENGINE_LOADED')
                && !fwLoaderTestHasPhpError($directRoot)
                && !fwLoaderTestHasPhpError($directFallback),
            trim($directRoot . ' | ' . $directFallback)
        );
    } finally {
        fwLoaderTestRemoveDir($base);
    }
}
