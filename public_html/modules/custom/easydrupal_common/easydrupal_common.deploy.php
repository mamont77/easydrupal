<?php

/**
 * @file
 * Deploy hooks for EasyDrupal Common.
 *
 * They run after the configuration import (drush deploy), so they can create
 * content that needs the imported configuration.
 *
 * cspell:ignore makedrupaleasy
 */

declare(strict_types=1);

/**
 * Create the "Privacy Policy" page at /privacy-policy.
 */
function easydrupal_common_deploy_create_privacy_policy_page(): string {
  $alias_storage = \Drupal::entityTypeManager()->getStorage('path_alias');
  // Access check is not relevant for path aliases; skip it if the page exists.
  $existing = $alias_storage->loadByProperties(['alias' => '/privacy-policy']);
  if ($existing) {
    return (string) t('The /privacy-policy page already exists; nothing created.');
  }

  $node = \Drupal::entityTypeManager()->getStorage('node')->create([
    'type' => 'page',
    'title' => 'Privacy Policy',
    'uid' => 1,
    'status' => 1,
    'body' => [
      'value' => _easydrupal_common_privacy_policy_html(),
      'format' => 'full_html',
    ],
    // Pathauto turns the title into /privacy-policy.
    'path' => ['pathauto' => TRUE],
  ]);
  $node->save();

  return (string) t('Created the Privacy Policy page (node @nid).', ['@nid' => $node->id()]);
}

/**
 * Returns the body of the Privacy Policy page.
 *
 * @return string
 *   The page body as full HTML.
 */
function _easydrupal_common_privacy_policy_html(): string {
  return <<<'HTML'
<p><em>Last updated: December 16, 2026</em></p>

<p>This page explains what personal data makedrupaleasy.com collects, why, and what choices you have. In short: the site works without any tracking, and optional services such as analytics, ads, videos, comments and share buttons only load after you allow them.</p>

<p><a href="#klaro" class="privacy-settings-button open-consent-manager" rel="open-consent-manager">Change my privacy settings</a></p>

<h3 id="who-i-am">Who is responsible for your data</h3>
<p>This website is run by <strong>Ruslan Piskarev</strong>, a Drupal developer based in Ukraine. I am the data controller for the personal data described here. If you have any questions about your data, please write to me through the <a href="/contact">contact form</a>.</p>

<h3 id="always">What happens on every visit</h3>
<h4>Server logs</h4>
<p>Like every website, the web server records basic technical details for each request: your IP address, the date and time, the page you asked for, your browser and operating system, and the page that sent you here. I use these logs only to keep the site running and secure, for example to find errors and block attacks. Drupal's own error log keeps only the most recent 1,000 entries, so older records are overwritten automatically.</p>
<h4>Country check</h4>
<p>To protect the site, your IP address is checked against a local country database on the server, and visits from a few countries are blocked. Your IP address is not sent anywhere for this check, and your location is not stored.</p>
<h4>Fonts, icons and code highlighting</h4>
<p>To display the pages correctly, your browser loads fonts from Google Fonts (Google), icons from Font Awesome (Fonticons, Inc.) and, on articles with code samples, highlighting scripts from cdnjs (Cloudflare, Inc.). These providers receive your IP address and browser details when the files are requested. I rely on my legitimate interest in a readable, working website for this (Article 6(1)(f) GDPR).</p>

<h3 id="cookies">Cookies and your consent</h3>
<p>The site uses a consent manager (Klaro!). When you first visit, it asks which optional services you allow. You can change your choice at any time with the cookie button in the bottom-left corner of every page or with the button at the top of this page.</p>
<h4>Essential cookies (always on)</h4>
<ul>
<li><strong>klaro</strong>: remembers your privacy choices for 180 days.</li>
<li><strong>Session cookie</strong>: only if you log in to the site. It keeps you logged in and is deleted when you log out or close the browser.</li>
</ul>
<h4>Optional services (only with your consent)</h4>
<ul>
<li><strong>Google Analytics</strong> (Google Ireland Ltd.): anonymous visit statistics, such as which articles are read most. Sets cookies starting with <code>_ga</code>. <a href="https://policies.google.com/privacy">Google's privacy policy</a>.</li>
<li><strong>Google AdSense</strong> (Google Ireland Ltd.): ads on article pages, which help pay for running this site. Google may use cookies to personalize and measure ads. <a href="https://policies.google.com/technologies/ads">How Google uses data for ads</a>.</li>
<li><strong>Disqus</strong> (Disqus, Inc.): the comment section under articles. Disqus may set its own cookies. <a href="https://disqus.com/privacy-policy/">Disqus privacy policy</a>.</li>
<li><strong>YouTube</strong> (Google Ireland Ltd.) and <strong>Vimeo</strong> (Vimeo.com, Inc.): embedded videos. <a href="https://policies.google.com/privacy">Google's privacy policy</a>, <a href="https://vimeo.com/privacy">Vimeo privacy policy</a>.</li>
<li><strong>AddToAny</strong> (AddToAny LLC): share buttons for social networks. <a href="https://www.addtoany.com/privacy">AddToAny privacy policy</a>.</li>
<li><strong>Google reCAPTCHA</strong> (Google Ireland Ltd.): checks that the contact and login forms are sent by a person and not a spam bot. <a href="https://policies.google.com/privacy">Google's privacy policy</a>.</li>
</ul>
<p>The legal basis for these services is your consent (Article 6(1)(a) GDPR). You can withdraw it at any time; this does not affect anything that happened before you withdrew it.</p>

<h3 id="contact-form">Contact form</h3>
<p>When you send a message through the contact form, I receive your name, email address and message by email. I use them only to answer you and to discuss a possible project. Messages are not stored on the website. I keep the email correspondence as long as needed for our conversation or project, and for as long as the law requires for business records. The form is also protected by a hidden spam trap that does not collect any data about you.</p>

<h3 id="transfers">Data transfers outside the EU</h3>
<p>Some of the providers listed above are based in the United States or process data there. Where a provider is certified under the EU-U.S. Data Privacy Framework or uses the European Commission's Standard Contractual Clauses, these protect your data during the transfer.</p>

<h3 id="rights">Your rights</h3>
<p>You have the right to:</p>
<ul>
<li>ask which personal data I hold about you and get a copy of it;</li>
<li>have incorrect data corrected;</li>
<li>have your data deleted or its use restricted;</li>
<li>receive your data in a portable format;</li>
<li>object to processing based on legitimate interest;</li>
<li>withdraw your consent at any time;</li>
<li>complain to a data protection authority, for example the one in the country where you live.</li>
</ul>
<p>To use any of these rights, just write to me through the <a href="/contact">contact form</a>. I will answer within one month.</p>

<h3 id="children">Children</h3>
<p>This site is for web professionals and is not aimed at children. I do not knowingly collect data from children under 16.</p>

<h3 id="changes">Changes to this policy</h3>
<p>I will update this page when the site starts or stops using a service. The date at the top shows the latest change. If the list of optional services changes, the consent manager will ask you again.</p>
HTML;
}
