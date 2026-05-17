(function () {
  'use strict';

  function serialize(form) {
    const params = new URLSearchParams(new FormData(form));

    Array.from(params.keys()).forEach(function (key) {
      if (!params.get(key)) {
        params.delete(key);
      }
    });

    return params;
  }

  function applyFilter(widget, pageUrl) {
    const form = widget.querySelector('.oc-filter__form');
    const productSelector = widget.dataset.productContainer || '#product-list';
    const params = serialize(form);
    const current = new URL(window.location.href);
    const ajax = new URL(widget.dataset.ajaxUrl.replace(/&amp;/g, '&'), window.location.origin);

    if (widget.dataset.categoryId && widget.dataset.categoryId !== '0') {
      params.set('category_id', widget.dataset.categoryId);
    }

    if (pageUrl) {
      const requested = new URL(pageUrl, window.location.origin);
      const requestedParams = new URLSearchParams(requested.search);

      if (requestedParams.get('page')) {
        params.set('page', requestedParams.get('page'));
      }
    }

    params.forEach(function (value, key) {
      ajax.searchParams.set(key, value);
    });

    widget.classList.add('oc-filter--loading');

    fetch(ajax.toString(), {headers: {'X-Requested-With': 'XMLHttpRequest'}})
      .then(function (response) { return response.json(); })
      .then(function (json) {
        const target = document.querySelector(productSelector);

        if (target && json.html) {
          const wrapper = document.createElement('div');
          wrapper.innerHTML = json.html;
          const replacement = wrapper.querySelector(productSelector) || wrapper.firstElementChild;
          target.replaceWith(replacement);

          const extras = wrapper.querySelector('.row.mt-3');
          const oldExtras = document.querySelector(productSelector + ' + .row.mt-3');

          if (extras && oldExtras) {
            oldExtras.replaceWith(extras);
          } else if (extras && replacement) {
            replacement.insertAdjacentElement('afterend', extras);
          }
        }

        current.searchParams.forEach(function (_value, key) {
          if (key.indexOf('ocf[') === 0 || key === 'page') {
            current.searchParams.delete(key);
          }
        });
        params.forEach(function (value, key) {
          if (key.indexOf('ocf[') === 0) {
            current.searchParams.set(key, value);
          }
        });
        history.replaceState(null, '', current.toString());
      })
      .finally(function () {
        widget.classList.remove('oc-filter--loading');
      });
  }

  document.addEventListener('submit', function (event) {
    const form = event.target.closest('.oc-filter__form');

    if (!form) {
      return;
    }

    event.preventDefault();
    applyFilter(form.closest('.oc-filter'));
  });

  document.addEventListener('change', function (event) {
    const select = event.target.closest('.oc-filter__select');

    if (select) {
      applyFilter(select.closest('.oc-filter'));
    }
  });

  document.addEventListener('click', function (event) {
    const reset = event.target.closest('.oc-filter__reset');

    if (reset) {
      reset.closest('.oc-filter__form').reset();
      reset.closest('.oc-filter').querySelectorAll('select').forEach(function (select) { select.value = ''; });
      applyFilter(reset.closest('.oc-filter'));
      return;
    }

    const pager = event.target.closest('#product-list + .row .pagination a');

    if (pager) {
      const widget = document.querySelector('.oc-filter');

      if (widget) {
        event.preventDefault();
        applyFilter(widget, pager.href);
      }
    }
  });
}());
