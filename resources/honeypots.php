<?php

/*
 * Paths that only a scanner asks a Laravel app for. A request counts when the app answers it with a 404, its path
 * matches a `honeypots` pattern and no `except` pattern does.
 *
 * Patterns are matched against the lower-cased, URL-decoded path, without the query string. A `*` may open or
 * close a pattern: '/x' is that exact path, '/x*' a prefix, '*x' a suffix and '*x*' anywhere in the path.
 *
 * The list is narrow on purpose, because a ban is permanent and a scanner needs only a few matches among its
 * hundreds of requests. Three rules keep it narrow:
 *
 * - Nothing a page loads by itself. One missing script or picture would otherwise ban every visitor of that page,
 *   so the file types under `except` never count, wherever they are.
 * - Nothing a person, a crawler or a mail client asks for unprompted: /login, /admin, /backup, /sitemap.xml,
 *   /favicon.ico, /autodiscover, and the file types an app may offer for download (.zip, .exe).
 * - A bare name counts only at the root, as an exact path ('/phpinfo'). Deeper down, a name must have a shape no
 *   article address has: a leading dot, a listed extension, a leading underscore or several segments. So
 *   '/blog/phpinfo-explained' never counts.
 */
return [

    'honeypots' => [

        // Hidden files and folders: .env, .git, .aws, .ssh, .vscode and whatever tool comes next.
        '*/.*',

        // Environment files under any name.
        '*.env*',
        '/env',
        '/env.json',
        '/env.txt',

        // Scripts of other stacks. A Laravel app serves none of them.
        '*.php*',
        '*.asp',
        '*.aspx',
        '*.ashx',
        '*.axd',
        '*.jsp',
        '*.jspa',
        '*.jspx',
        '*.cgi',
        '*.cfm',
        '*.do',
        '*.action',

        // Configuration files.
        '*.yml',
        '*.yaml',
        '*.ini',
        '*.conf',
        '*.cfg',
        '*.config',
        '*.toml',
        '*.properties',
        '*.tfstate*',
        '*.tfvars',
        '/auth.json',
        '/dockerfile',
        '/jenkinsfile',
        '/procfile',
        '*/sftp-config.json',
        '*/app/etc/local.xml',
        '*/filezilla.xml',
        '*/recentservers.xml',
        '*/sitemanager.xml',
        '*/vendor/composer/*',

        // Credentials and keys.
        '/credentials',
        '/secrets',
        '/aws-credentials',
        '/aws_credentials',
        '/vault-token',
        '*credentials.json',
        '*secrets.json',
        '*secret.json',
        '*service-account.json',
        '*service_account.json',
        '*serviceaccount.json',
        '*serviceaccountkey.json',
        '*/id_rsa',
        '*/id_rsa.pub',
        '*/id_dsa',
        '*/id_ecdsa',
        '*/id_ed25519',
        '*/authorized_keys',
        '*/_netrc',
        '*/run/secrets/*',
        '*.pem',
        '*.key',
        '*.ppk',
        '*.p12',
        '*.pfx',
        '*.jks',
        '*.keystore',

        // Dumps, backups and what editors leave behind.
        '*.sql*',
        '*.sqlite*',
        '*.db',
        '*.mdb',
        '*.rdb',
        '*.aof',
        '*.bak',
        '*.old',
        '*.orig',
        '*.save',
        '*.swp',
        '*.backup',
        '*~',
        '/backup.zip',
        '/backup.tar.gz',
        '/backup.tgz',
        '/backup.rar',
        '/backup.7z',
        '/dump.zip',

        // Logs.
        '*.log',
        '/error_log',

        // Tools and panels of other stacks.
        '/phpinfo',
        '*/phpinfo.*',
        '*/_profiler*',
        '/actuator',
        '*/actuator/*',
        '/server-status',
        '/server-info',
        '/phpmyadmin',
        '*/phpmyadmin/*',
        '/adminer',
        '/cgi-bin',
        '*/cgi-bin/*',
        '*/web-inf/*',
        '*/vendor/phpunit/*',
        '*/_ignition/execute-solution',
        '*/cvs/root',
        '*/cvs/entries',
        '*/_darcs/*',
        '*/debug/default/view*',
        '/debug/vars',
        '/debug/pprof',
        '/debug/pprof/*',
        '/v2/_catalog',
        '/configprops',
        '/heapdump',
        '/jolokia',
        '/jolokia/*',
        '/solr/*',
        '/manager/html',
        '/hnap1',

        // System files and cloud metadata.
        '*/etc/passwd*',
        '*/proc/self/*',
        '*/latest/meta-data/*',

        // WordPress.
        '/wp-config',
        '*/wp-config.*',
        '*/wp-admin',
        '*/wp-admin/*',
        '*/wp-includes',
        '*/wp-includes/*',
        '*/wp-json',
        '*/wp-json/*',
        '*/wp-content/plugins*',
        '*/wp-content/themes*',
    ],

    'except' => [

        // Browsers, password managers and certificate authorities read from here.
        '/.well-known*',

        // The front controller is the one .php name a Laravel address may hold.
        '/index.php*',

        // A site that once ran WordPress still has its pictures embedded on other sites.
        '*/wp-content/uploads/*',

        // What a page loads by itself: pictures, styles, scripts, fonts and media.
        '*.png',
        '*.jpg',
        '*.jpeg',
        '*.gif',
        '*.webp',
        '*.avif',
        '*.svg',
        '*.ico',
        '*.bmp',
        '*.css',
        '*.js',
        '*.mjs',
        '*.map',
        '*.woff',
        '*.woff2',
        '*.ttf',
        '*.otf',
        '*.eot',
        '*.mp4',
        '*.webm',
        '*.mov',
        '*.mp3',
        '*.m4a',
        '*.ogg',
        '*.wav',
        '*.pdf',
    ],

];
