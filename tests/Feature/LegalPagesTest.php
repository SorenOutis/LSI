<?php

test('guests can visit the privacy policy page', function () {
    $this->withoutVite();
    $this->get(route('privacy'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Privacy')
            ->has('canRegister')
        );
});

test('guests can visit the terms page', function () {
    $this->withoutVite();
    $this->get(route('terms'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Terms')
            ->has('canRegister')
        );
});

test('guests can visit the cookie policy page', function () {
    $this->withoutVite();
    $this->get(route('cookies'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Cookies')
            ->has('canRegister')
        );
});

test('sitemap lists the legal pages', function () {
    $content = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($content)
        ->toContain('/privacy')
        ->toContain('/terms')
        ->toContain('/cookies');
});

test('welcome footer links to the legal pages and cookie settings', function () {
    $source = file_get_contents(resource_path('js/components/welcome/WelcomeFooter.vue'));

    expect($source)
        ->toContain('/privacy')
        ->toContain('/terms')
        ->toContain('/cookies')
        ->toContain('Cookie settings')
        ->toContain('CookieConsentBanner');
});

test('cookie banner is mounted in app and auth layouts', function () {
    expect(file_get_contents(resource_path('js/layouts/app/AppSidebarLayout.vue')))
        ->toContain('CookieConsentBanner');
    expect(file_get_contents(resource_path('js/layouts/auth/AuthCardLayout.vue')))
        ->toContain('CookieConsentBanner');
});

test('cookie banner records a stored acknowledgement and links the cookie policy', function () {
    $source = file_get_contents(resource_path('js/components/CookieConsentBanner.vue'));

    expect($source)
        ->toContain('lsi-cookie-consent')
        ->toContain('/cookies')
        ->toContain('Got it')
        ->toContain('advertising cookies');

    expect($source)->not->toContain('There is no advertising tracking');
});

test('legal copy discloses Google ads and drops the no-tracking claim', function () {
    $privacy = file_get_contents(resource_path('js/pages/Privacy.vue'));
    $cookies = file_get_contents(resource_path('js/pages/Cookies.vue'));
    $banner = file_get_contents(resource_path('js/components/CookieConsentBanner.vue'));

    foreach ([$privacy, $cookies, $banner] as $source) {
        expect($source)->not->toContain('There is no advertising tracking');
        expect($source)->not->toContain('We do not share data with advertisers');
    }

    expect($privacy)
        ->toContain('Google AdSense')
        ->toContain('Google Ad Settings');

    expect($cookies)
        ->toContain('Google AdSense')
        ->toContain('https://adssettings.google.com')
        ->toContain('https://www.aboutads.info/choices');
});

test('register form asks for privacy consent and discloses data collection', function () {
    $source = file_get_contents(resource_path('js/pages/auth/Register.vue'));

    expect($source)
        ->toContain('/privacy')
        ->toContain('/terms')
        ->toContain('Privacy Policy')
        ->toContain('We collect your name');
});

test('support form links the privacy policy', function () {
    $source = file_get_contents(resource_path('js/pages/Support.vue'));

    expect($source)->toContain('/privacy');
});

test('anonymous feed makes no encryption or absolute anonymity claims', function () {
    $source = file_get_contents(resource_path('js/pages/Ngl.vue'));

    expect($source)
        ->not->toContain('encryption')
        ->not->toContain('Encrypting')
        ->not->toContain('100% Anonymous')
        ->not->toContain('elite encryption')
        ->toContain('Your name is never shown');
});

test('legal pages and banner use plain punctuation only', function () {
    $files = [
        resource_path('js/pages/Privacy.vue'),
        resource_path('js/pages/Terms.vue'),
        resource_path('js/pages/Cookies.vue'),
        resource_path('js/components/CookieConsentBanner.vue'),
    ];

    foreach ($files as $file) {
        $source = file_get_contents($file);

        expect($source)->not->toContain("\u{2014}", "Em dash found in {$file}")
            ->and($source)->not->toContain("\u{2013}", "En dash found in {$file}")
            ->and($source)->not->toContain("\u{2026}", "Ellipsis character found in {$file}");
    }
});

test('terms and privacy cover refunds, AI and certificate disclaimers, subprocessors, governing law, and RA 10173 roles', function () {
    $terms = file_get_contents(resource_path('js/pages/Terms.vue'));
    $privacy = file_get_contents(resource_path('js/pages/Privacy.vue'));

    expect($terms)
        ->toContain('refund policy')
        ->toContain('not government-accredited academic degrees')
        ->toContain('may contain mistakes or inaccuracies')
        ->toContain('RA 8293')
        ->toContain('Republic of the Philippines')
        ->toContain('Personal Information Controller');

    expect($privacy)
        ->toContain('Polar')
        ->toContain('Echo AI')
        ->toContain('verified publicly')
        ->toContain('RA 10173')
        ->toContain('Personal Information Processor');
});

test('public contact links use hello@koamishin.dev instead of the school email', function () {
    foreach ([
        'js/components/welcome/WelcomeFooter.vue',
        'js/components/welcome/EchoPromptCta.vue',
        'js/pages/About.vue',
    ] as $file) {
        $source = file_get_contents(resource_path($file));

        expect($source)
            ->not->toContain('poweredbyrazer022@dccp.edu.ph')
            ->toContain('hello@koamishin.dev');
    }
});

test('educator onboarding asks for terms, privacy, and school guardian consent', function () {
    $source = file_get_contents(resource_path('js/pages/Educator/Onboarding.vue'));

    expect($source)
        ->toContain('/terms')
        ->toContain('/privacy')
        ->toContain('guardian consent for learners');
});

test('lesson video embeds use youtube-nocookie.com and include a title attribute', function () {
    $source = file_get_contents(resource_path('js/pages/Courses/Lesson.vue'));

    expect($source)
        ->toContain('https://www.youtube-nocookie.com/embed/')
        ->not->toContain('https://www.youtube.com/embed/')
        ->toContain(':title=');
});

test('cookie banner offers Essential only and opting out suppresses AdSense on public pages', function () {
    $banner = file_get_contents(resource_path('js/components/CookieConsentBanner.vue'));

    expect($banner)
        ->toContain('Essential only')
        ->toContain('lsi_ad_consent');

    $html = $this->withCookie('lsi_ad_consent', 'essential')
        ->get('/')
        ->assertOk()
        ->getContent();

    expect($html)
        ->not->toContain('adsbygoogle.js')
        ->toContain('<meta name="ads-eligible" content="no">');
});
