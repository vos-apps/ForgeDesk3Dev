{{-- Picking a panic asks for its strike and trim. Include once, before the page's own script. --}}
<script>
(function () {
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const maker = i => String(i?.manufacturer || '').toLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
  const label = i => esc(i.name) + (i.pn ? ' — ' + esc(i.pn) : '') + (i.needs_review ? ' (needs review)' : '');
  const option = (i, note, selected) => `<option value="${i.id}" ${selected ? 'selected' : ''}>${label(i)}${note ? ` (${note})` : ''}</option>`;
  const group = (title, options) => options.length ? `<optgroup label="${esc(title)}">${options.join('')}</optgroup>` : '';

  window.PanicCompanions = {
    /**
     * Fill `el` with the strike and trim choices for `item`, or empty it when `item` isn't a panic.
     * `categories` is the hardware catalog (each with its items); `linkedIds` are the items already there.
     */
    render(el, item, categories, linkedIds = []) {
      const cat = name => categories.find(c => c.name === name);
      const panics = cat('Panic');
      if (!item || !panics || item.category_id != panics.id) { el.innerHTML = ''; return; }

      const active = c => (c?.items || []).filter(i => i.active !== false);
      const linked = new Set(linkedIds.map(Number));
      const type = (panics.subcategories || []).find(s => s.id == item.subcategory_id)?.name;
      const own = i => maker(i) !== '' && maker(i) === maker(item);

      // A strike known to fit another type of panic is left out; one with no type set is offered and says so.
      const strikes = active(cat('Strike'));
      const fits = strikes.filter(i => !type || !(i.strike_types || []).length || i.strike_types.includes(type));
      const def = strikes.find(i => i.id == item.default_strike_item_id);
      const there = strikes.find(i => linked.has(i.id) && (i === def || own(i)));
      const strikeNote = i => i === def ? 'default' : (type && !(i.strike_types || []).length ? 'type not set' : '');
      const choices = [def, ...fits.filter(i => i !== def && own(i))].filter(Boolean);
      const strikeHtml = (there ? `<option value="" selected>Already here: ${label(there)}</option>` : (def ? '' : '<option value="">— no strike —</option>'))
        + choices.map(i => option(i, strikeNote(i), !there && i === def)).join('')
        + group('Other manufacturers', fits.filter(i => i !== def && !own(i)).map(i => option(i, strikeNote(i))));

      const trims = active(cat('Panic Trim'));
      const trimHtml = '<option value="">— no trim —</option>' + trims.filter(own).map(i => option(i)).join('')
        + group('Other manufacturers', trims.filter(i => !own(i)).map(i => option(i)));

      el.innerHTML = `
        <div class="row g-2 align-items-end rounded bg-body-tertiary p-2 mx-0 mt-2">
          <div class="col-md-5"><label class="form-label mb-1">Strike for this panic<select class="form-select form-select-sm mt-1 pc-strike">${strikeHtml}</select></label></div>
          <div class="col-md-5"><label class="form-label mb-1">Trim for this panic<select class="form-select form-select-sm mt-1 pc-trim">${trimHtml}</select></label></div>
        </div>`;
    },

    /** What was chosen in `el`; empty when no panic is being added. */
    read(el) {
      const value = cls => parseInt(el?.querySelector(cls)?.value, 10) || null;
      const chosen = {};
      if (value('.pc-strike')) chosen.strike_item_id = value('.pc-strike');
      if (value('.pc-trim')) chosen.trim_item_id = value('.pc-trim');
      return chosen;
    },

    /** For the set editors: `rows` plus the strike and trim chosen in each row's `el`, as rows of their own. */
    expand(rows) {
      const out = rows.map(r => r.row);
      rows.forEach(({ row, el }) => Object.entries(this.read(el)).forEach(([field, id]) => {
        // Marked as this panic's strike, so its default isn't added as well.
        const mark = field === 'strike_item_id' ? { for_panic: true } : {};
        const there = out.find(r => r.item_id == id && (r.leaf === 'both' || r.leaf === row.leaf));
        if (there) { Object.assign(there, mark); return; }
        out.push({ item_id: id, quantity: row.quantity, series: row.series, leaf: row.leaf, notes: null, function_ids: [], ...mark });
      }));
      return out;
    },
  };
})();
</script>
