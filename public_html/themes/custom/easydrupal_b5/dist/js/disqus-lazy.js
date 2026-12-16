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
 * - When the Klaro! consent manager has a "disqus" service, no Disqus script
 *   loads before the visitor allows it. Until then #disqus_thread shows a
 *   "Load comments" placeholder.
 *
 * cspell:ignore disqus klaro
 */
((Drupal, drupalSettings, once) => {
  // The module's other scripts (disqus_ga.js, disqus_notification.js) add
  // their callbacks to this object, as with the original js/disqus.js.
  Drupal.disqus = Drupal.disqus || {};

  /**
   * Starts loading Disqus this far before the comments reach the viewport.
   */
  const ROOT_MARGIN = '600px 0px';

  /**
   * Name of the Klaro! service that controls Disqus.
   */
  const KLARO_SERVICE = 'disqus';

  /**
   * Checks whether Klaro! manages consent for Disqus on this page.
   *
   * @return {boolean}
   *   TRUE if the Klaro! settings contain the Disqus service.
   */
  function consentManaged() {
    const klaroSettings = drupalSettings.klaro;
    return Boolean(
      klaroSettings &&
      klaroSettings.config &&
      Array.isArray(klaroSettings.config.services) &&
      klaroSettings.config.services.some(
        (service) => service.name === KLARO_SERVICE,
      ),
    );
  }

  /**
   * Runs the callback with the Klaro! consent manager once it is ready.
   *
   * The Klaro! library is deferred and its Drupal behavior may run after this
   * one, so wait for the library and then for the end of the current
   * behaviors run.
   *
   * @param {function} callback
   *   Receives the manager, or null if Klaro! did not start.
   */
  function whenKlaroReady(callback) {
    const run = () => {
      setTimeout(() => {
        const behavior = Drupal.behaviors.klaro;
        callback(behavior && behavior.manager ? behavior.manager : null);
      }, 0);
    };
    const script = document.getElementById('klaro-js');
    if (typeof window.klaro === 'undefined' && script) {
      script.addEventListener('load', run, { once: true });
    } else {
      run();
    }
  }

  /**
   * Calls the callback once, as soon as the visitor allows Disqus.
   *
   * @param {function} callback
   *   The function that loads Disqus.
   * @param {function} [onBlocked]
   *   Called with the manager if Disqus is not allowed yet.
   */
  function withConsent(callback, onBlocked) {
    if (!consentManaged()) {
      callback();
      return;
    }
    whenKlaroReady((manager) => {
      // Klaro! failed to start: keep comments blocked, as it would.
      if (!manager) {
        return;
      }
      if (manager.getConsent(KLARO_SERVICE)) {
        callback();
        return;
      }
      const watcher = {
        update(watchedManager, eventType) {
          if (
            eventType === 'applyConsents' &&
            watchedManager.getConsent(KLARO_SERVICE)
          ) {
            watchedManager.unwatch(watcher);
            callback();
          }
        },
      };
      manager.watch(watcher);
      if (onBlocked) {
        onBlocked(manager);
      }
    });
  }

  /**
   * Shows a "Load comments" placeholder inside the Disqus container.
   *
   * @param {HTMLElement} thread
   *   The #disqus_thread element.
   * @param {object} manager
   *   The Klaro! consent manager.
   */
  function showPlaceholder(thread, manager) {
    const placeholder = document.createElement('div');
    placeholder.className = 'disqus-consent';
    placeholder.innerHTML = `
      <p class="disqus-consent__text">${Drupal.t(
        'Comments are provided by Disqus. Disqus loads only after you allow it, because it may set cookies and process your data.',
      )}</p>
      <div class="disqus-consent__actions">
        <button type="button" class="disqus-consent__button">${Drupal.t(
          'Load comments',
        )}</button>
        <button type="button" class="disqus-consent__settings" aria-haspopup="dialog">${Drupal.t(
          'Privacy settings',
        )}</button>
      </div>`;
    placeholder
      .querySelector('.disqus-consent__button')
      .addEventListener('click', () => {
        manager.updateConsent(KLARO_SERVICE, true);
        manager.saveAndApplyConsents();
      });
    placeholder
      .querySelector('.disqus-consent__settings')
      .addEventListener('click', () => {
        if (window.klaro && Drupal.behaviors.klaro.config) {
          window.klaro.show(Drupal.behaviors.klaro.config, true);
        }
      });
    thread.appendChild(placeholder);
  }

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

          // Lazy loading: wait until the comments get close to the viewport.
          const loadWhenVisible = () => {
            const placeholder = thread.querySelector('.disqus-consent');
            if (placeholder) {
              placeholder.remove();
            }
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
          };

          withConsent(loadWhenVisible, (manager) =>
            showPlaceholder(thread, manager),
          );
        });
      }

      // Comment counts on listings are small and load without lazy loading,
      // but also only with consent.
      if (settings.disqusComments) {
        once('disqusComments', 'body', context).forEach(() => {
          withConsent(() => {
            window.disqus_shortname = settings.disqusComments;
            loadDisqusScript(settings.disqusComments, 'count.js');
          });
        });
      }
    },
  };
})(Drupal, window.drupalSettings || {}, once);
