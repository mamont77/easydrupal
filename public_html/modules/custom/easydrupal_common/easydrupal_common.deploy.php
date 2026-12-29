<?php

/**
 * @file
 * Deploy hooks for EasyDrupal Common.
 *
 * They run after the configuration import (drush deploy), so they can create
 * content that needs the imported configuration.
 *
 * cspell:ignore makedrupaleasy sourse geshi klaro adsense fieldable
 */

declare(strict_types=1);

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;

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
 * Move article "Sourse Code" paragraphs and conclusions into the body.
 *
 * Code becomes Highlight JS blocks, so the GeSHi field can be removed later.
 * The old field values stay in the database; their fields are hidden.
 */
function easydrupal_common_deploy_move_source_code_to_body(): string {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  // Access check is disabled: this is a system task that must see all
  // articles, published or not.
  $nids = $storage->getQuery()
    ->accessCheck(FALSE)
    ->condition('type', 'article')
    ->sort('nid')
    ->execute();

  $moved = 0;
  /** @var \Drupal\node\NodeInterface $node */
  foreach ($storage->loadMultiple($nids) as $node) {
    $appendix = _easydrupal_common_article_code_and_conclusion_html($node);
    if ($appendix === '') {
      continue;
    }
    $body = $node->get('body')->first();
    $node->get('body')->setValue([
      'value' => rtrim((string) ($body?->get('value')->getValue() ?? '')) . "\n" . $appendix,
      'summary' => (string) ($body?->get('summary')->getValue() ?? ''),
      'format' => 'full_html',
    ]);
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Moved the source code and conclusion into the body (Highlight JS).');
    // Pure restructuring: keep the "changed" date.
    $node->setSyncing(TRUE);
    $node->save();
    $moved++;
  }

  return (string) t('Moved source code and conclusions into the body of @count articles.', ['@count' => $moved]);
}

/**
 * Builds the body HTML for an article's code paragraphs and conclusion.
 *
 * @param \Drupal\node\NodeInterface $node
 *   The article.
 *
 * @return string
 *   HTML to append to the body, or an empty string if there is nothing.
 */
function _easydrupal_common_article_code_and_conclusion_html($node): string {
  $parts = [];

  $paragraphs = $node->hasField('field_sourse_code_paragraph') ? $node->get('field_sourse_code_paragraph') : NULL;
  if ($paragraphs instanceof EntityReferenceFieldItemListInterface) {
    foreach ($paragraphs->referencedEntities() as $paragraph) {
      if (!$paragraph instanceof FieldableEntityInterface) {
        continue;
      }
      $top = trim((string) $paragraph->get('field_top_description')->value);
      if ($top !== '') {
        $parts[] = $top;
      }
      $file = trim((string) $paragraph->get('field_file_path')->value);
      if ($file !== '') {
        $parts[] = '<p class="source-code-file"><strong>File:</strong> <code>' . htmlspecialchars($file, ENT_QUOTES) . '</code></p>';
      }
      $code = (string) $paragraph->get('field_code')->sourcecode;
      if (trim($code) !== '') {
        $language = _easydrupal_common_highlight_js_language((string) $paragraph->get('field_code')->language);
        $parts[] = _easydrupal_common_highlight_js_block($code, $language);
      }
      $description = trim((string) $paragraph->get('field_description')->value);
      if ($description !== '') {
        $parts[] = $description;
      }
    }
  }

  if ($node->hasField('field_conclusions')) {
    $conclusion = trim((string) $node->get('field_conclusions')->value);
    if ($conclusion !== '') {
      $parts[] = '<div class="article-conclusion"><h2>Conclusion</h2>' . $conclusion . '</div>';
    }
  }

  return implode("\n", $parts);
}

/**
 * Maps a GeSHi language name to a Highlight JS language.
 *
 * @param string $geshi_language
 *   The GeSHi language, for example "html4strict".
 *
 * @return string
 *   The Highlight JS language.
 */
function _easydrupal_common_highlight_js_language(string $geshi_language): string {
  $map = [
    'php' => 'php',
    'javascript' => 'javascript',
    'jquery' => 'javascript',
    'css' => 'css',
    'diff' => 'diff',
    'html4strict' => 'xml',
    'html5' => 'xml',
    'twig' => 'twig',
    'yaml' => 'yml',
    'text' => 'plaintext',
  ];
  return $map[$geshi_language] ?? 'plaintext';
}

/**
 * Builds a code block in the markup the Highlight JS CKEditor plugin stores.
 *
 * @param string $code
 *   The source code.
 * @param string $language
 *   The Highlight JS language.
 *
 * @return string
 *   The <highlight-js> element.
 */
function _easydrupal_common_highlight_js_block(string $code, string $language): string {
  $config = [
    'text' => str_replace(["\r\n", "\r"], "\n", $code),
    'language' => $language,
    'role_copy_access' => [
      'anonymous' => 0,
      'authenticated' => 0,
      'administrator' => 0,
    ],
    'role_based_copy' => FALSE,
  ];
  $json = htmlspecialchars((string) json_encode($config), ENT_QUOTES);
  return '<highlight-js data-plugin-config="' . $json . '" data-plugin-id="language_select">&nbsp;</highlight-js>';
}

/**
 * Update "Drupal 10:" and "Drupal 11:" articles to Drupal 12.
 *
 * Only articles whose title starts with "Drupal 10:" or "Drupal 11:" change:
 * their title, meta tags, summary and body say "Drupal 12", and the Version
 * field gets the 12.x term (other versions stay). URL aliases are kept.
 */
function easydrupal_common_deploy_update_articles_to_drupal_12(): string {
  $entity_type_manager = \Drupal::entityTypeManager();
  $terms = $entity_type_manager->getStorage('taxonomy_term')->loadByProperties([
    'vid' => 'versions',
    'name' => '12.x',
  ]);
  $term = reset($terms);
  if (!$term) {
    return (string) t('The 12.x version term does not exist; nothing changed.');
  }

  $storage = $entity_type_manager->getStorage('node');
  // Access check is disabled: this is a system task that must see all
  // articles, published or not.
  $nids = $storage->getQuery()
    ->accessCheck(FALSE)
    ->condition('type', 'article')
    ->condition('title', 'Drupal 1', 'STARTS_WITH')
    ->sort('nid')
    ->execute();

  $pattern = '/\bDrupal(\s|&nbsp;)+1[01]\b/u';
  $replacement = 'Drupal${1}12';
  $pathauto_state = \Drupal::keyValue('pathauto_state.node');
  $updated = 0;

  /** @var \Drupal\node\NodeInterface $node */
  foreach ($storage->loadMultiple($nids) as $node) {
    if (!preg_match('/^Drupal 1[01]:/', $node->getTitle())) {
      continue;
    }
    $node->setTitle(preg_replace($pattern, $replacement, $node->getTitle()));

    $body = $node->get('body')->first();
    if ($body) {
      $node->get('body')->setValue([
        'value' => preg_replace($pattern, $replacement, (string) $body->get('value')->getValue()),
        'summary' => preg_replace($pattern, $replacement, (string) $body->get('summary')->getValue()),
        'format' => $body->get('format')->getValue(),
      ]);
    }

    if ($node->hasField('field_meta_tags') && !$node->get('field_meta_tags')->isEmpty()) {
      $node->get('field_meta_tags')->value = preg_replace($pattern, $replacement, (string) $node->get('field_meta_tags')->value);
    }

    $version_ids = array_map('intval', array_column($node->get('field_version')->getValue(), 'target_id'));
    if (!in_array((int) $term->id(), $version_ids, TRUE)) {
      $node->get('field_version')->appendItem(['target_id' => $term->id()]);
    }

    // Keep the current URL alias: skip Pathauto for this save, then restore
    // the node's Pathauto setting for later edits.
    $previous_state = $pathauto_state->get($node->id());
    $node->get('path')->pathauto = 0;
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Updated for Drupal 12: title, text and the 12.x version.');
    $node->save();
    if ($previous_state === NULL) {
      $pathauto_state->delete($node->id());
    }
    else {
      $pathauto_state->set($node->id(), $previous_state);
    }
    $updated++;
  }

  return (string) t('Updated @count articles to Drupal 12.', ['@count' => $updated]);
}

/**
 * Move the Google AdSense block to the "Embed code" text format.
 *
 * The "Restricted HTML" format now filters HTML and would remove the ad code.
 * "Embed code" keeps it, and still waits for the visitor's consent (Klaro).
 */
function easydrupal_common_deploy_move_adsense_block_to_embed_code(): string {
  $blocks = \Drupal::entityTypeManager()->getStorage('block_content')->loadByProperties([
    'uuid' => '9e9ec6c0-7a8a-46d1-bdfe-febaa30677a8',
  ]);
  $block = reset($blocks);
  if (!$block instanceof FieldableEntityInterface || $block->get('body')->format !== 'restricted_html') {
    return (string) t('The AdSense block does not use Restricted HTML; nothing changed.');
  }

  $block->get('body')->format = 'embed_code';
  $block->save();

  return (string) t('Moved the AdSense block to the "Embed code" text format.');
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
