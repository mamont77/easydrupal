/**
 * @file
 * Loads Disqus comments only when the comment area comes into view.
 *
 * Replaces js/disqus.js of the Disqus module (see libraries-override in
 * easydrupal_b5.info.yml). Differences from the module script:
 * - embed.js (about 250 KiB plus its own requests) is loaded only when
 *   #disqus_thread gets close to the viewport, not on page load.
 * - disqus_config() writes to the Disqus config object ("this") instead of
 *   the body element, which threw "Cannot set properties of undefined
 *   (setting 'remote_auth_s3')" on every article.
 *
 * cspell:ignore disqus
 */
((Drupal, once) => {
  // The module's other scripts (disqus_ga.js, disqus_notification.js) add
  // their callbacks to this object, as with the original js/disqus.js.
  Drupal.disqus = Drupal.disqus || {};

  /**
   * Starts loading Disqus this far before the comments reach the viewport.
   */
  const ROOT_MARGIN = '600px 0px';

  /**
   * Adds a script element for a Disqus script of the forum.
   *
   * @param {string} shortname
   *   The Disqus forum shortname.
   * @param {string} file
   *   The script file name, for example "embed.js".
   */
  function loadDisqusScript(shortname, file) {
    const script = document.createElement('script');
    script.src = `https://${shortname}.disqus.com/${file}`;
    script.async = true;
    script.setAttribute('data-timestamp', String(Date.now()));
    document.body.appendChild(script);
  }

  /**
   * Sets the global variables and the config callback Disqus reads.
   *
   * @param {object} disqus
   *   The drupalSettings.disqus object.
   */
  function setDisqusGlobals(disqus) {
    window.disqus_shortname = disqus.domain;
    window.disqus_url = disqus.url;
    window.disqus_title = disqus.title;
    window.disqus_identifier = disqus.identifier;
    window.disqus_def_name = disqus.name || '';
    window.disqus_def_email = disqus.email || '';

    // Disqus calls this with "this" set to its config object.
    window.disqus_config = function disqusConfig() {
      if (disqus.language) {
        this.language = disqus.language;
      }
      if (disqus.remote_auth_s3) {
        this.page.remote_auth_s3 = disqus.remote_auth_s3;
      }
      if (disqus.api_key) {
        this.page.api_key = disqus.api_key;
      }
      if (disqus.sso) {
        this.sso = disqus.sso;
      }
      if (disqus.callbacks) {
        Object.keys(disqus.callbacks).forEach((key) => {
          disqus.callbacks[key].forEach((name) => {
            const fn = name
              .split('.')
              .reduce(
                (scope, part) => (scope ? scope[part] : undefined),
                window,
              );
            if (typeof fn === 'function') {
              this.callbacks[key].push(fn);
            }
          });
        });
      }
    };
  }

  /**
   * Drupal Disqus behavior with lazy loading.
   */
  Drupal.behaviors.disqus = {
    attach(context, settings) {
      if (settings.disqus) {
        once('disqus', '#disqus_thread', context).forEach((thread) => {
          setDisqusGlobals(settings.disqus);
          const load = () =>
            loadDisqusScript(settings.disqus.domain, 'embed.js');

          if (!('IntersectionObserver' in window)) {
            load();
            return;
          }
          const observer = new IntersectionObserver(
            (entries) => {
              if (entries.some((entry) => entry.isIntersecting)) {
                observer.disconnect();
                load();
              }
            },
            { rootMargin: ROOT_MARGIN },
          );
          observer.observe(thread);
        });
      }

      // Comment counts on listings are small and stay as they were.
      if (settings.disqusComments) {
        once('disqusComments', 'body', context).forEach(() => {
          window.disqus_shortname = settings.disqusComments;
          loadDisqusScript(settings.disqusComments, 'count.js');
        });
      }
    },
  };
})(Drupal, once);
