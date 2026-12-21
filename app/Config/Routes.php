<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', 'Home::index');

$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attemptLogin');
$routes->get('register', 'Auth::register');
$routes->post('register', 'Auth::attemptRegister');
$routes->post('logout', 'Auth::logout');
$routes->get('session/expired', 'Auth::expired');
$routes->get('share/(:num)/(:num)/([a-f0-9]{64})', 'Media::share/$1/$2/$3');
$routes->get('actorimg/(\d+)\.jpg', 'Avcode::actorimg/$1');   // actress photos for NFO files (Plex reads them without a login)
$routes->get('share-hw/(:num)/(:num)/([a-f0-9]{64})', 'Collect::share/$1/$2/$3');

// YouTube downloads + subtitles + summary: public, no login
$routes->get('youtube', 'Youtube::index');
$routes->post('youtube', 'Youtube::add');
$routes->get('youtube/(:num)', 'Youtube::show/$1');
$routes->get('youtube/(:num)/status', 'Youtube::status/$1');
$routes->get('youtube/(:num)/file', 'Youtube::file/$1');
$routes->get('youtube/(:num)/thumb', 'Youtube::thumb/$1');
$routes->get('youtube/(:num)/sub/([\w.-]+)\.(vtt|srt|txt)', 'Youtube::sub/$1/$2/$3');
$routes->post('youtube/(:num)/analyze', 'Youtube::analyze/$1');
$routes->post('youtube/(:num)/retry', 'Youtube::retry/$1');
$routes->post('youtube/(:num)/delete', 'Youtube::delete/$1');

// Chrome extension (token auth, no session/CSRF)
$routes->get('xapi/status', 'XApi::status');
$routes->post('xapi/posts', 'XApi::posts');
$routes->post('xapi/import', 'XApi::import');
$routes->post('xapi/scheduled', 'XApi::scheduled');
$routes->get('xapi/jobs/(:num)', 'XApi::job/$1');
$routes->get('xapi/queue', 'XApi::queue');
$routes->post('xapi/queue/(:num)', 'XApi::queueDone/$1');
$routes->post('xapi/purge/(:num)', 'XApi::purge/$1');
$routes->get('xapi/devices', 'XApi::devices');
$routes->post('xapi/devices/(:num)', 'XApi::device/$1');

$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->get('account', 'Settings::index');
    $routes->get('settings', 'Settings::index');
    $routes->post('settings/account', 'Settings::account');
    $routes->post('settings/auto', 'Settings::auto');
    $routes->post('settings/drafts', 'Settings::drafts');
    $routes->post('settings/cookies/([a-z]+)', 'Settings::uploadCookie/$1');
    $routes->post('settings/cookies/([a-z]+)/delete', 'Settings::deleteCookie/$1');

    $routes->get('xwatch', 'XWatchPage::index');
    $routes->get('xwatch/panel', 'Library::xwatchFragment');
    $routes->get('xwatch/checks', 'XWatchPage::checks');
    $routes->post('xwatch/telegram', 'XWatchPage::telegram');
    $routes->post('xwatch/settings', 'XWatchPage::save');
    $routes->post('xwatch/token', 'XWatchPage::token');
    $routes->post('xwatch/device/(:num)', 'XWatchPage::device/$1');
    $routes->post('xwatch/check', 'XWatchPage::checkNow');
    $routes->post('xwatch/posts/(:num)/delete', 'XWatchPage::deletePost/$1');
    $routes->post('xwatch/purge', 'XWatchPage::purgeStart');
    $routes->post('xwatch/purge/prefs', 'XWatchPage::purgePrefs');
    $routes->post('xwatch/purge/(:num)', 'XWatchPage::purgeReport/$1');
    $routes->get('xwatch/purge/(:num)', 'XWatchPage::purgeState/$1');
    $routes->get('xwatch/purge/(:num)/log', 'XWatchPage::purgeLog/$1');

    $routes->get('keywords', 'Keywords::index');
    $routes->post('api/keywords', 'Keywords::create');
    $routes->post('api/keywords/seed', 'Keywords::seed');
    $routes->post('api/keywords/collapse-all', 'Keywords::collapseAll');
    $routes->post('api/keywords/reorder', 'Keywords::reorder');
    $routes->post('api/keywords/(:num)', 'Keywords::update/$1');
    $routes->post('api/keywords/(:num)/collapse', 'Keywords::collapse/$1');
    $routes->post('api/keywords/(:num)/delete', 'Keywords::delete/$1');
    $routes->get('keywords/(:num)/image/(:segment)', 'Keywords::image/$1/$2');
    $routes->post('api/keywords/(:num)/image', 'Keywords::imageUpload/$1');
    $routes->post('api/keywords/(:num)/image/crop', 'Keywords::imageCrop/$1');
    $routes->post('api/keywords/(:num)/image/delete', 'Keywords::imageDelete/$1');

    $routes->get('library', 'Library::index');
    $routes->post('library/upload', 'Library::upload');
    $routes->post('library/delete', 'Library::bulkDelete');
    $routes->post('library/category', 'Library::bulkCategory');
    $routes->post('library/convert', 'Convert::bulk');
    $routes->post('api/upload/init', 'Upload::init');
    $routes->post('api/upload/chunk', 'Upload::chunk');
    $routes->post('api/upload/finish', 'Upload::finish');
    $routes->post('api/upload/abort', 'Upload::abort');
    $routes->get('library/(:num)', 'Library::show/$1');
    $routes->post('library/(:num)/delete', 'Library::delete/$1');
    $routes->post('library/(:num)/split', 'Library::split/$1');
    $routes->get('media/(:num)/thumb', 'Media::thumb/$1');
    $routes->get('media/(:num)/file', 'Media::file/$1');
    $routes->get('media/(:num)/proxy', 'Media::proxy/$1');
    $routes->get('media/(:num)/strip', 'Media::strip/$1');

    $routes->get('fonts/([a-z0-9]+)', 'Media::font/$1');
    $routes->get('edit/(:num)', 'Edit::index/$1');
    $routes->get('bgm/(:num)/file', 'Edit::bgmFile/$1');
    $routes->post('api/edit/(:num)', 'Edit::submit/$1');
    $routes->get('api/edit/(:num)/pool', 'Edit::pool/$1');
    $routes->post('api/edit/(:num)/autosub', 'Edit::autosub/$1');
    $routes->get('api/edit/(:num)/autosub/(:num)', 'Edit::autosubStatus/$1/$2');
    $routes->post('api/edit/(:num)/track', 'Edit::track/$1');
    $routes->get('api/assets', 'Assets::index');
    $routes->post('api/assets', 'Assets::upload');
    $routes->post('api/assets/(:num)/delete', 'Assets::delete/$1');
    $routes->get('assets/(:num)/file', 'Assets::file/$1');
    $routes->get('assets/(:num)/thumb', 'Assets::thumb/$1');
    $routes->post('api/prefs/watermark', 'Prefs::watermark');
    $routes->get('api/jobs/(:num)', 'Jobs::show/$1');
    $routes->get('api/jobs', 'Jobs::index');
    $routes->post('api/jobs/(:num)/retry', 'Jobs::retry/$1');
    $routes->post('api/jobs/(:num)/cancel', 'Jobs::cancel/$1');
    $routes->post('api/jobs/(:num)/dismiss', 'Jobs::dismiss/$1');
    $routes->get('api/media/(:num)', 'Media::info/$1');
    $routes->post('api/media/(:num)/rename', 'Media::rename/$1');
    $routes->post('api/media/(:num)/category', 'Media::category/$1');
    $routes->post('api/media/(:num)/sharelink', 'Media::shareLink/$1');
    $routes->post('api/media/(:num)/xtext', 'Media::xText/$1');
    $routes->post('api/convert/(:num)', 'Convert::submit/$1');
    $routes->post('api/import/inspect', 'Import::inspect');
    $routes->post('api/import/duplicates', 'Import::duplicates');
    $routes->post('api/import', 'Import::submit');

    $routes->group('xquote', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'XQuote::index');
        $routes->post('refresh', 'XQuote::refresh');
        $routes->post('used', 'XQuote::used');
    });
    $routes->group('collect', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Collect::index');
        $routes->get('(:num)', 'Collect::show/$1');
        $routes->get('log', 'Collect::log');
        $routes->get('media/(:num)', 'Collect::file/$1');
        $routes->post('(:num)/library', 'Collect::toLibrary/$1');
        $routes->post('(:num)/xlinks', 'Collect::xLinks/$1');
        $routes->post('cookies', 'Collect::cookies');
        $routes->get('idols', 'Collect::idols');
        $routes->post('idols', 'Collect::idolSave');
        $routes->post('(:num)/used', 'Collect::used/$1');
        $routes->post('(:num)/delete', 'Collect::delete/$1');
    });

    $routes->group('ssul', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Ssul::index');
        $routes->get('status', 'Ssul::status');
        $routes->post('jobs', 'Ssul::create');
        $routes->post('auto', 'Ssul::auto');
        $routes->post('(:num)/save', 'Ssul::save/$1');
        $routes->post('(:num)/draft', 'Ssul::draft/$1');
        $routes->post('(:num)/redo', 'Ssul::redo/$1');
        $routes->post('(:num)/delete', 'Ssul::delete/$1');
    });

    $routes->group('fanfic', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Fanfic::index');
        $routes->get('status', 'Fanfic::status');
        $routes->post('jobs', 'Fanfic::create');
        $routes->get('config', 'Fanfic::config');
        $routes->post('config', 'Fanfic::saveConfig');
        $routes->post('seed', 'Fanfic::seed');
        $routes->post('learn', 'Fanfic::learn');
        $routes->post('auto', 'Fanfic::auto');
        $routes->post('(:num)/save', 'Fanfic::save/$1');
        $routes->post('(:num)/draft', 'Fanfic::draft/$1');
        $routes->post('(:num)/redo', 'Fanfic::redo/$1');
        $routes->post('(:num)/next', 'Fanfic::next/$1');
        $routes->post('(:num)/delete', 'Fanfic::delete/$1');
    });
    $routes->group('hssul', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Hssul::index');
        $routes->get('status', 'Hssul::status');
        $routes->post('post/(:num)/make', 'Hssul::make/$1');
        $routes->post('post/(:num)/pick', 'Hssul::pick/$1');
        $routes->post('post/(:num)/hide', 'Hssul::hide/$1');
        $routes->post('job/(:num)/save', 'Hssul::save/$1');
        $routes->post('job/(:num)/image', 'Hssul::image/$1');
        $routes->post('job/(:num)/draft', 'Hssul::draft/$1');
        $routes->post('job/(:num)/redo', 'Hssul::redo/$1');
        $routes->post('job/(:num)/delete', 'Hssul::delete/$1');
    });

    $routes->group('hnews', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Hnews::index');
        $routes->get('status', 'Hnews::status');
        $routes->get('pulse', 'Hnews::pulse');
        $routes->get('topic/(:num)', 'Hnews::items/$1');
        $routes->post('topic/(:num)/make', 'Hnews::make/$1');
        $routes->post('topic/(:num)/hide', 'Hnews::hide/$1');
        $routes->post('job/(:num)/save', 'Hnews::save/$1');
        $routes->post('job/(:num)/image', 'Hnews::image/$1');
        $routes->post('job/(:num)/draft', 'Hnews::draft/$1');
        $routes->post('job/(:num)/redo', 'Hnews::redo/$1');
        $routes->post('job/(:num)/delete', 'Hnews::delete/$1');
    });

    $routes->group('qwen', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Qwen::index');
        $routes->get('state', 'Qwen::state');
        $routes->post('chat', 'Qwen::chat');
        $routes->get('tail/(:segment)', 'Qwen::tail/$1');
        $routes->get('peek/(:segment)', 'Qwen::peek/$1');
        $routes->post('stop/(:segment)', 'Qwen::stop/$1');
        $routes->post('unload', 'Qwen::unload');
    });
    $routes->group('gemma', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Qwen::index');
        $routes->get('state', 'Qwen::state');
        $routes->post('chat', 'Qwen::chat');
        $routes->get('tail/(:segment)', 'Qwen::tail/$1');
        $routes->get('peek/(:segment)', 'Qwen::peek/$1');
        $routes->post('stop/(:segment)', 'Qwen::stop/$1');
        $routes->post('unload', 'Qwen::unload');
    });

    $routes->group('avcode', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Avcode::index');
        $routes->get('search', 'Avcode::search');
        $routes->get('proxy', 'Avcode::proxy');
        $routes->get('image', 'Avcode::image');
        $routes->post('record', 'Avcode::record');
        $routes->get('history', 'Avcode::history');
        $routes->get('cover/(auto|up)/([A-Za-z0-9-]+)', 'Avcode::coverGet/$1/$2');
        $routes->post('cover/([A-Za-z0-9-]+)', 'Avcode::coverUp/$1');
        $routes->post('poster', 'Avcode::poster');
        $routes->get('dups', 'Avcode::dups');
        $routes->get('dirs', 'Avcode::dirs');
        $routes->get('lib', 'Avcode::lib');
        $routes->post('lib', 'Avcode::lib');
        $routes->post('lib/fill', 'Avcode::libFill');
        $routes->get('merge', 'Avcode::merge');
        $routes->post('merge', 'Avcode::merge');
        $routes->post('dups', 'Avcode::dups');
        $routes->post('dups/delete', 'Avcode::dupDelete');
        $routes->post('dups/rename', 'Avcode::dupRename');
        $routes->get('folders', 'Avcode::folders');
        $routes->post('folders', 'Avcode::folders');
        $routes->get('files', 'Avcode::files');
        $routes->get('actors', 'Avcode::actors');
        $routes->post('actors/match', 'Avcode::actorMatch');
        $routes->post('actors/save', 'Avcode::actorSave');
        $routes->post('actors/pick', 'Avcode::actorPick');
        $routes->post('actors/dmm', 'Avcode::actorDmm');
        $routes->post('actors/unimage', 'Avcode::actorUnimage');
        $routes->get('actors/img/(:num)/(manual|avdbs|dmm)', 'Avcode::actorSrc/$1/$2');
        $routes->post('actors/image/(:num)', 'Avcode::actorImage/$1');
        $routes->post('nfo', 'Avcode::nfo');
        $routes->post('parts', 'Avcode::partsRename');
        $routes->post('translate', 'Avcode::translate');
    });

    $routes->group('ops', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('status', 'Ops::status');
        $routes->post('switch', 'Ops::switch');
        $routes->post('unload', 'Ops::unload');
        $routes->post('pause', 'Ops::pause');
    });

    $routes->group('drafts', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Drafts::index');
        $routes->get('status', 'Drafts::status');
        $routes->post('(:num)/save', 'Drafts::save/$1');
        $routes->post('(:num)/approve', 'Drafts::approve/$1');
        $routes->post('(:num)/xfill', 'Drafts::xfill/$1');
        $routes->post('mode', 'Drafts::mode');
        $routes->post('slots', 'Drafts::slots');
        $routes->post('(:num)/unapprove', 'Drafts::unapprove/$1');
        $routes->post('(:num)/reject', 'Drafts::reject/$1');
        $routes->post('(:num)/regen', 'Drafts::regen/$1');
        $routes->post('(:num)/photos', 'Drafts::photos/$1');
        $routes->match(['GET', 'POST'], '(:num)/video', 'Drafts::video/$1');
        $routes->get('(:num)/source', 'Drafts::source/$1');
        $routes->post('(:num)/copy', 'Drafts::copy/$1');
        $routes->post('(:num)/delete', 'Drafts::delete/$1');
        $routes->post('(:num)/ocr', 'Drafts::ocr/$1');
    });

    $routes->group('admin', ['filter' => 'admin'], static function (RouteCollection $routes) {
        $routes->get('', 'Admin::index');
        $routes->post('users/(:num)', 'Admin::update/$1');
        $routes->post('categories', 'Admin::addCategory');
        $routes->post('categories/(:num)', 'Admin::category/$1');
        $routes->post('bgm', 'Admin::addBgm');
        $routes->post('bgm/(:num)', 'Admin::bgm/$1');
        $routes->get('logs', 'Logs::index');
        $routes->get('logs/data', 'Logs::data');
    });
    $routes->post('log/js', 'Logs::js');
});
