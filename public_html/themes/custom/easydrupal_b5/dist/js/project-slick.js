/**
 * @file
 * easyDrupal project functionality.
 */
(function ($, Drupal, once) {
  'use strict';

  /**
   * Replaces Slick 1.6 listbox/option roles with the carousel pattern.
   *
   * Slick marks the track as role="listbox" and the slides as role="option",
   * which describes a select widget, not an image carousel, and leaves the
   * listbox without an accessible name. Following the WAI-ARIA carousel
   * pattern, the slider becomes a labelled region and each slide a labelled
   * group.
   *
   * @param {object} slick
   *   The Slick instance.
   */
  function applyCarouselSemantics(slick) {
    var $realSlides = slick.$slides.not('.slick-cloned');
    var count = $realSlides.length;

    slick.$slider.attr({
      role: 'region',
      'aria-roledescription': Drupal.t('carousel'),
      'aria-label': Drupal.t('Project screenshots'),
    });
    slick.$slideTrack.removeAttr('role');
    $realSlides.each(function (i) {
      $(this)
        .attr({
          role: 'group',
          'aria-roledescription': Drupal.t('slide'),
          'aria-label': Drupal.t('@index of @count', {
            '@index': i + 1,
            '@count': count,
          }),
        })
        .removeAttr('aria-describedby');
    });
  }

  /**
   * Slick for Project Slider.
   *
   * @type {{attach: Drupal.behaviors.slick.attach}}
   */
  Drupal.behaviors.slick = {
    attach: function (context, settings) {
      once(
        'projectSlider',
        '.field--name-field-project-images-media',
        context,
      ).forEach(function (projectSlider) {
        var $slider = $(projectSlider);

        // Slick re-runs initADA() after "init" and "afterChange" fire, so
        // the roles are fixed right after it instead of in event handlers.
        $slider.on('init', function (event, slick) {
          var initAda = slick.initADA;
          slick.initADA = function () {
            initAda.call(slick);
            applyCarouselSemantics(slick);
          };
        });

        $slider.slick({
          // slide: '.media',
          slidesToShow: 1,
          slidesToScroll: 1,
          // mobileFirst: true,
          // adaptiveHeight: true,
          // centerMode: true,
          // centerPadding: '10%',
          dots: false,
          arrows: true,
          prevArrow:
            '<button type="button" class="slick-prev"><span class="fa-solid fa-chevron-left" aria-hidden="true"></span> ' +
            Drupal.t('Previous') +
            '</button>',
          nextArrow:
            '<button type="button" class="slick-next">' +
            Drupal.t('Next') +
            ' <span class="fa-solid fa-chevron-right" aria-hidden="true"></span></button>',
        });
      });
    },
  };
})(jQuery, Drupal, once);
