<?php

// Render only the assisted-intake form; no patient records or database writes.
require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$source = file_get_contents(resource_path('views/admin/walkin.blade.php'));
$start = strpos($source, '<form id="formRegisterStudent">');
$end = strpos($source, '</form>', $start) + strlen('</form>');
$markup = Illuminate\Support\Facades\Blade::render('<div class="walkin-assisted-container"><div id="registerForm">'.substr($source, $start, $end - $start).'</div></div>', ['basePrefix' => '/admin'], true);
$layout = file_get_contents(resource_path('views/layouts/admin.blade.php'));
[$before, $after] = explode("@stack('styles')", $layout, 2);
$css = '';
$voiceSupport = file_get_contents(resource_path('views/partials/student_voice_input_support.blade.php'));
foreach ([$before, $source, $after, $voiceSupport, file_get_contents(resource_path('views/partials/system_footer.blade.php'))] as $viewSource) {
    preg_match_all('~<style\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>(.*?)</style>~s', $viewSource, $matches);
    foreach ($matches[1] as $style) {
        $css .= preg_replace('~\{\{.*?\}\}~s', '', $style)."\n";
    }
}
preg_match('~<script\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>(.*?)</script>~s', $voiceSupport, $voiceScript);
echo json_encode(['markup' => $markup, 'css' => $css, 'voiceScript' => $voiceScript[1]], JSON_THROW_ON_ERROR);
