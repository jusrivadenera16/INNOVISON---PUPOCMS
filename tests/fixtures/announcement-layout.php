<?php

// Production form, modal and styles with synthetic bulletins; no database access.
require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$source = file_get_contents(resource_path('views/admin/announcements.blade.php'));
$between = function (string $start, string $end) use ($source): string {
    $a = strpos($source, $start);
    $b = $a === false ? false : strpos($source, $end, $a);
    if ($a === false || $b === false) {
        throw new RuntimeException('Announcement fixture anchor missing: '.$start);
    }

    return substr($source, $a, $b - $a);
};
$hero = $between('<section class="announcement-hero">', '<div class="announcement-grid">');
$composer = $between('<section class="announcement-card announcement-composer">', '</section>').'</section>';
$archive = $between('<div class="announcement-archive-modal" id="archivedAnnouncementsModal"', '<div class="announcement-archive-body">')
    .'<div class="announcement-archive-body">No archived announcements.</div></div></div>';
$bulletins = '<section class="announcement-card"><div class="announcement-card-head"><h3 class="announcement-card-title">Active Bulletins</h3></div><div class="announcement-list">';
for ($i = 1; $i <= 5; $i++) {
    $bulletins .= '<article class="announcement-item priority-warning"><span class="announcement-status">Warning</span><h3>Clinic bulletin '.$i.'</h3><p>Schedule updates and clinic advisories.</p><p>Expires: Never</p></article>';
}
$bulletins .= '</div><div id="fixtureBulletinsEnd">Showing 1 to 5 of 13 records</div></section>';
$markup = \Illuminate\Support\Facades\Blade::render('<div class="announcement-page">'.$hero.'<div class="announcement-grid">'.$composer.$bulletins.'</div>'.$archive.'</div>', [
    'lastUpdated' => now(),
    'announcementStats' => ['active' => 13],
    'priorityLabels' => ['urgent' => 'Urgent', 'info' => 'Info', 'warning' => 'Warning', 'health' => 'Health', 'event' => 'Event'],
], true);
$css = '';
$layout = file_get_contents(resource_path('views/layouts/admin.blade.php'));
[$beforePageStyles, $afterPageStyles] = explode("@stack('styles')", $layout, 2);
foreach ([$beforePageStyles, $source, $afterPageStyles, file_get_contents(resource_path('views/partials/system_footer.blade.php'))] as $viewSource) {
    preg_match_all('~<style\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>(.*?)</style>~s', $viewSource, $matches);
    foreach ($matches[1] as $style) {
        $style = preg_replace_callback('~\{\{\s*asset\([\'"]([^\'"]+)[\'"]\).*?\}\}~s', fn ($match) => 'http://localhost/'.$match[1], $style);
        $css .= preg_replace('~\{\{.*?\}\}~s', '', $style)."\n";
    }
}
preg_match('~<script\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>(.*?)</script>~s', $source, $script);
echo json_encode(['markup' => $markup, 'css' => $css, 'script' => $script[1]], JSON_THROW_ON_ERROR);
