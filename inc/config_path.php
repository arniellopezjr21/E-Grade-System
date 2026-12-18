<?php
/**
 * Saan hahanapin ang config ng database, ayon sa pagkakasunod:
 *   1. EGRADE_CONFIG (para sa tests)
 *   2. config.php sa folder ng app
 *   3. egrade-config.php sa alinmang folder sa itaas ng app (hanggang 6 na antas), hal. sa labas ng public_html.
 * Ang ika-3 ay para hindi mawala ang config kapag pinalitan ng Git deploy ang buong folder ng app.
 */
function egrade_config_path(string $appRoot): string
{
    $env = getenv('EGRADE_CONFIG');
    if ($env) { return $env; }
    $local = $appRoot . '/config.php';
    if (is_file($local)) { return $local; }
    $dir = $appRoot;
    for ($i = 0; $i < 6; $i++) {
        $parent = dirname($dir);
        if ($parent === $dir) { break; }
        $dir = $parent;
        $candidate = $dir . '/egrade-config.php';
        if (@is_file($candidate)) { return $candidate; }
    }
    return $local;
}
