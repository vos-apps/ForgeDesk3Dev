{{-- Hardware manufacturer dropdowns: pick a name already in use, or add a new one. Include once, before the page's own script. --}}
<script>
(function () {
  const key = s => String(s || '').toLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
  const ADD = '__add__';

  /** Fill `select` with every manufacturer in `items` (hardware parts), keeping `current` chosen. */
  window.fillManufacturerSelect = function (select, items, current) {
    const names = [...new Set(items.map(i => i.manufacturer).filter(Boolean).concat(current || []))]
      .sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }));
    select.replaceChildren(new Option('— none —', ''), ...names.map(n => new Option(n, n)), new Option('+ Add new manufacturer…', ADD));
    select.value = current || '';
    select._last = select.value;
    select.onchange = () => {
      if (select.value !== ADD) { select._last = select.value; return; }
      const typed = (prompt('New manufacturer name') || '').trim().replace(/\s+/g, ' ');
      const same = typed && [...select.options].find(o => o.value && o.value !== ADD && key(o.value) === key(typed));
      if (same) {
        if (same.value !== typed) showNotification(`Using "${same.value}", which is already on the list.`, 'info');
        select.value = same.value;
      } else if (typed) {
        select.add(new Option(typed, typed), select.options.length - 1);
        select.value = typed;
      } else {
        select.value = select._last;
      }
      select._last = select.value;
    };
  };
})();
</script>
