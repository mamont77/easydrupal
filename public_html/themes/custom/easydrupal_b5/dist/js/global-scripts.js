/**
 * @file
 * easyDrupal global functionality.
 */
(function ($, Drupal, once) {
  'use strict';

  // The Klaro! consent manager blocks the Google Analytics snippet until the
  // visitor allows it, but google_analytics.js still calls gtag() when links
  // are clicked. Without this stub every such click throws "gtag is not
  // defined". The GA snippet replaces the stub once the visitor consents.
  if (typeof window.gtag !== 'function') {
    window.gtag = function gtagNoConsent() {};
  }

  // Klaro! links ("privacy settings", the floating cookie button) call
  // klaro.show(config), which only shows the notice again until the visitor
  // has made a first choice. Open the full settings dialog instead. Runs in
  // the capture phase, before the Klaro! module's own click handler.
  document.addEventListener(
    'click',
    function (event) {
      const link = event.target.closest(
        '[rel*="open-consent-manager"], [href*="#klaro"], .open-consent-manager',
      );
      const klaroBehavior = Drupal.behaviors.klaro;
      if (!link || !window.klaro || !klaroBehavior || !klaroBehavior.config) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      window.klaro.show(klaroBehavior.config, true);
    },
    true,
  );

  /**
   * Whether the visitor asked the OS for reduced motion.
   *
   * @return {boolean}
   *   TRUE when animations should be skipped.
   */
  function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  /**
   * Other Tweaks.
   *
   * @type {{attach: Drupal.behaviors.OtherTweaks.attach}}
   */
  Drupal.behaviors.OtherTweaks = {
    attach: function (context) {
      let $upper = $('.upper', context);

      $(once('upperBehavior', '.upper', context)).each(function () {
        $(this).on('click', function (event) {
          event.preventDefault();
          const target = document.getElementById('main-content');
          const moveFocus = function () {
            // Keep keyboard focus in step with the scroll (WCAG 2.2 SC 2.4.3).
            if (target) {
              target.focus({ preventScroll: true });
            }
          };
          // Honour prefers-reduced-motion (WCAG 2.2 SC 2.3.3).
          if (prefersReducedMotion()) {
            window.scrollTo(0, 0);
            moveFocus();
          } else {
            $('html, body')
              .animate({ scrollTop: 0 }, 1000)
              .promise()
              .done(moveFocus);
          }
          return false;
        });
      });

      $(window).scroll(function () {
        const duration = prefersReducedMotion() ? 0 : 400;
        if ($(this).scrollTop() > 300) {
          $upper.fadeIn(duration);
        } else {
          $upper.fadeOut(duration);
        }
      });
    },
  };

  /**
   * Makes horizontally scrollable code blocks reachable by keyboard.
   *
   * Long lines in <pre>/<code> scroll sideways. Keyboard users can only
   * scroll a region that can take focus (WCAG 2.2 SC 2.1.1), so overflowing
   * blocks get tabindex="0" and an accessible name.
   *
   * @type {{attach: Drupal.behaviors.easydrupalScrollableCode.attach}}
   */
  Drupal.behaviors.easydrupalScrollableCode = {
    attach: function (context) {
      const blocks = once(
        'easydrupalScrollableCode',
        'pre, pre > code',
        context,
      );
      const update = function () {
        blocks.forEach(function (el) {
          const scrollable = el.scrollWidth > el.clientWidth;
          if (scrollable && !el.hasAttribute('tabindex')) {
            el.setAttribute('tabindex', '0');
            el.setAttribute('role', 'region');
            el.setAttribute('aria-label', Drupal.t('Code example'));
            el.dataset.easydrupalScrollable = 'true';
          } else if (!scrollable && el.dataset.easydrupalScrollable) {
            el.removeAttribute('tabindex');
            el.removeAttribute('role');
            el.removeAttribute('aria-label');
            delete el.dataset.easydrupalScrollable;
          }
        });
      };
      if (blocks.length) {
        // highlight.js re-renders code after page load; check once it is done
        // and whenever the viewport changes.
        window.requestAnimationFrame(update);
        window.addEventListener('load', update);
        window.addEventListener('resize', Drupal.debounce(update, 200));
      }
    },
  };
})(jQuery, Drupal, once);
