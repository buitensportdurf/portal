<?php

namespace Deployer;

require_once 'recipe/common.php';
require_once 'contrib/crontab.php';

// Project name
set('application', 'durfportal');

// Project repository
set('repository', 'git@github.com:buitensportdurf/portal.git');

// [Optional] Allocate tty for git clone. Default value is false.
set('git_tty', true);

// Shared files/dirs between deploys 
set('shared_dirs', ['var/log', 'var/sessions', 'var/storage/photos', 'public/uploads']);
set('shared_files', ['.env.local']);
//set('writable_dirs', ['var']);
set('migrations_config', '');
set('allow_anonymous_stats', false);

set('bin/console', fn() => parse('{{release_path}}/bin/console'));

set('keep_releases', 2);

// Hosts
host('portal.buitensportdurf.nl')
    ->setRemoteUser('www-data')
    ->set('branch', function () {
        return input()->getOption('branch') ?: 'master';
    })
    ->set('deploy_path', '~/portal.buitensportdurf.nl');

// Synced into the www-data crontab after each deploy, between "###< durfportal" markers
add('crontab:jobs', [
    '15 3 * * * cd {{current_path}} && {{bin/php}} bin/console app:recurring-events:generate --no-interaction >> {{deploy_path}}/shared/var/log/cron.log 2>&1',
    // Does nothing until EVENT_REMINDERS_ENABLED is switched on
    '0 9 * * * cd {{current_path}} && {{bin/php}} bin/console app:events:send-reminders --no-interaction >> {{deploy_path}}/shared/var/log/cron.log 2>&1',
    // Does nothing until Conscribo is set up (CONSCRIBO_ACCOUNT)
    '30 4 * * * cd {{current_path}} && {{bin/php}} bin/console app:members:sync --no-interaction >> {{deploy_path}}/shared/var/log/cron.log 2>&1',
]);

set('console_options', function () {
    return '--no-interaction';
});

desc('Clear cache');
task('cache:clear', function () {
    run('{{bin/php}} {{bin/console}} cache:clear {{console_options}} --no-warmup');
});

desc('Warm up cache');
task('cache:warmup', function () {
    run('{{bin/php}} {{bin/console}} cache:warmup {{console_options}}');
});

desc('Migrate database');
task('database:migrate', function () {
    $options = '--allow-no-migration';
    if (get('migrations_config') !== '') {
        $options = sprintf('%s --configuration={{release_path}}/{{migrations_config}}', $options);
    }

    run(sprintf('{{bin/php}} {{bin/console}} doctrine:migrations:migrate %s {{console_options}}', $options));
//    run('{{bin/php}} {{bin/console}} doctrine:schema:update --force');
});

desc('Give events without a slug one');
task('database:assign-slugs', function () {
    run('{{bin/php}} {{bin/console}} app:events:assign-slugs {{console_options}}');
});

// assets/vendor is not committed: the importmap packages are downloaded on every deploy, then
// every asset is written to public/assets with a content hash in its name for cache busting.
desc('Download importmap packages');
task('assets:importmap', fn() => run('{{bin/php}} {{bin/console}} importmap:install {{console_options}}'));

// The downloads must match the checksums committed in assets/vendor.sha256, so a changed file on
// the CDN stops the deploy. Refresh them with `composer pin-assets` after changing importmap.php.
desc('Verify importmap packages');
task('assets:verify', fn() => run('cd {{release_path}}/assets/vendor && sha256sum --check --strict --quiet ../vendor.sha256'));

desc('Compile versioned assets');
task('assets:compile', fn() => run('{{bin/php}} {{bin/console}} asset-map:compile {{console_options}}'));

desc('Transfers information about current git commit to server');
task('deployment:log', function () { //https://stackoverflow.com/questions/59686270/how-to-log-deployments-in-deployer
    $branch = parse('{{branch}}');
    $date = date('Y-m-d H:i:s');
    $commitHashShort = runLocally('git rev-parse --short HEAD');
//    $commitHash = runLocally('git rev-parse HEAD');
    $commit = explode(PHP_EOL, runLocally('git log -1 --pretty="%H%n%ci"'));
    $commitHash = $commit[0];
    $commitDate = $commit[1];

//    $line = sprintf('%s %s branch="%s" hash="%s"', $date, $commitHashShort, $branch, $commitHash);
    $array = [
        'branch' => $branch,
        'date' => $date,
        'commitHashShort' => $commitHashShort,
        'commitHashLong' => $commitHash,
        'commitDate' => $commitDate,
    ];
    $json = json_encode($array, JSON_PRETTY_PRINT);

    runLocally("echo '$json' > release.json");
    upload('release.json', '{{release_path}}/release.json');
});

desc('Shows current deployed version');
task('deploy:current', function () {
    $current = run('readlink {{deploy_path}}/current');
    writeln("Current deployed version: $current");
});

desc('Deploy project');
task('deploy', [
    'deploy:prepare',
    'deploy:vendors',
    'assets:importmap',
    'assets:verify',
    'assets:compile',
    // Before the cache is warmed: the container reads release.json when it
    // is compiled, to tell Sentry which release is running.
    'deployment:log',
    'cache:clear',
    'cache:warmup',
    'database:migrate',
    // Only does something for events from before slugs, but the links break without it
    'database:assign-slugs',
    'deploy:symlink',
    'deploy:unlock',
    'deploy:cleanup',
    'deploy:current',
]);

after('deploy', 'deploy:success');
after('deploy:success', 'crontab:sync');

// [Optional] if deploy fails automatically unlock.
after('deploy:failed', 'deploy:unlock');
