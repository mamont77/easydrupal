/**
 * @file
 * Filters the commands in the "Drush and dr commands" section of the report.
 *
 * The same code runs on the report page, as a behavior, and in the HTML
 * export, which has no scripts of Drupal. So the texts are in data
 * attributes, with the plural forms where the text depends on a number.
 */

((Drupal, once) => {
  // The data is JSON from ReportBuilder::getPluralForms(): the plural forms
  // of the text, and which form to use for each count.
  const formatPlural = (data, count) => {
    const { forms, index } = JSON.parse(data);
    return forms[index[Math.min(count, index.length - 1)]].replace(
      '@count',
      count,
    );
  };

  const init = (section) => {
    const filter = section.querySelector('[data-us-commands-filter]');
    const toggle = section.querySelector('[data-us-commands-toggle]');
    const uninstalled = section.querySelector('[data-us-commands-uninstalled]');
    const noMatch = section.querySelector('[data-us-commands-no-match]');
    const status = section.querySelector('[data-us-commands-status]');
    const projects = section.querySelectorAll('[data-us-commands-project]');
    let timer;

    const update = () => {
      const query = filter.value.trim().toLowerCase();
      const showUninstalled = toggle ? toggle.checked : false;
      let shown = 0;
      let uninstalledMatches = 0;
      projects.forEach((project) => {
        let matched = 0;
        project
          .querySelectorAll('[data-us-commands-search]')
          .forEach((command) => {
            const match = command.dataset.usCommandsSearch.includes(query);
            command.hidden = !match;
            matched += match ? 1 : 0;
          });
        project.hidden = matched === 0;
        const count = project.querySelector('[data-us-commands-count]');
        if (!count.dataset.usCommandsAll) {
          count.dataset.usCommandsAll = count.textContent;
        }
        count.textContent = query
          ? count.dataset.usCommandsCount.replace('@matched', matched)
          : count.dataset.usCommandsAll;
        if (uninstalled && uninstalled.contains(project)) {
          uninstalledMatches += matched;
        } else {
          shown += matched;
        }
      });
      // Hide a list when no command in it matches, so no empty box remains.
      section.querySelectorAll('.us-commands__projects').forEach((list) => {
        list.hidden = !list.querySelector(
          '[data-us-commands-project]:not([hidden])',
        );
      });
      if (uninstalled) {
        uninstalled.hidden = !showUninstalled || uninstalledMatches === 0;
      }
      if (showUninstalled) {
        shown += uninstalledMatches;
        uninstalledMatches = 0;
      }

      const data = noMatch.dataset;
      let message = '';
      if (query && shown === 0) {
        message = (
          uninstalled && !showUninstalled
            ? data.usCommandsNoInstalledMatch
            : data.usCommandsNoMatch
        ).replace('@query', filter.value.trim());
        if (uninstalledMatches) {
          message += ` ${formatPlural(data.usCommandsHiddenMatches, uninstalledMatches)}`;
        }
      }
      noMatch.textContent = message;
      noMatch.hidden = message === '';

      // Update the live region 500 ms after the last key press, so screen
      // readers read the count once and not on every key press.
      clearTimeout(timer);
      timer = setTimeout(() => {
        status.textContent = query
          ? formatPlural(status.dataset.usCommandsStatus, shown)
          : '';
      }, 500);
    };

    // The checkbox shows and hides the commands of modules that are not
    // installed, so the summary of the details element is not needed.
    if (uninstalled) {
      uninstalled.querySelector('summary').hidden = true;
      uninstalled.open = true;
      toggle.addEventListener('change', update);
    }
    filter.addEventListener('input', update);
    // The report page is a form. Enter in the filter does not submit it.
    filter.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
      }
    });
    section.querySelector('[data-us-commands-toolbar]').hidden = false;
    update();
  };

  if (Drupal && once) {
    Drupal.behaviors.upgradeStatusCommands = {
      attach(context) {
        once('us-commands', '[data-us-commands]', context).forEach(init);
      },
    };
  } else {
    document.querySelectorAll('[data-us-commands]').forEach(init);
  }
})(window.Drupal, window.once);
