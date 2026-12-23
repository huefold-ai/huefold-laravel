/*! HueFold Autopilot (huefold/laravel) | MIT | https://huefold.com/developers */
/**
 * The panel of <x-huefold::autopilot>: brief → price → write → review → fill the site's own form.
 * It never saves anything; the person presses the form's own button. All calls go to the site's own
 * routes, so no HueFold key is ever here.
 */
(() => {
  'use strict';

  const POLL_MS = 2000;
  const PATIENCE_MS = 300000;

  const el = (tag, attributes = {}, ...children) => {
    const node = document.createElement(tag);
    for (const [name, value] of Object.entries(attributes)) {
      if (value === false || value === null || value === undefined) continue;
      if (name === 'class') node.className = value;
      else if (name === 'onclick') node.addEventListener('click', value);
      else node.setAttribute(name, value === true ? '' : value);
    }
    node.append(...children.filter(child => child !== null && child !== undefined));
    return node;
  };
  const button = (text, onclick, kind = '') => el('button', { type: 'button', class: `hf-ap-button ${kind}`.trim(), onclick }, text);
  const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
  const newKey = () => (crypto.randomUUID ? crypto.randomUUID() : Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join(''));
  const words = html => { const text = new DOMParser().parseFromString(html.replace(/<\//g, ' </'), 'text/html').body.textContent.trim(); return text ? text.split(/\s+/).length : 0; };

  /** Reads and fills the site's fields, whatever widget sits on top of them. */
  class Form {
    constructor(form, fields) { this.form = form; this.fields = fields; }

    control(name) {
      const found = Array.from(this.form.elements).filter(node => node.name === name || node.name === `${name}[]`);
      return found.find(node => node.type !== 'hidden') ?? found[0] ?? null;
    }

    tiny(control) { return control.id && window.tinymce?.get ? window.tinymce.get(control.id) : null; }

    text(name) {
      const control = this.control(name);
      if (!control) return '';
      if (control instanceof HTMLSelectElement) return Array.from(control.selectedOptions).filter(option => option.value !== '').map(option => option.textContent.trim()).join(', ');
      const text = (this.tiny(control)?.getContent() ?? control.value ?? '').trim();
      // An empty editor still holds an empty paragraph.
      return /^<[a-z]/i.test(text) && !words(text) && !/<(?:img|video|audio|iframe|table|hr)\b/i.test(text) ? '' : text;
    }

    ids(name) {
      const control = this.control(name);
      if (control instanceof HTMLSelectElement) return Array.from(control.selectedOptions).map(option => option.value);
      return Array.from(this.form.elements).filter(node => node.name === `${name}[]` && node.checked).map(node => node.value);
    }

    context() {
      const context = {};
      for (const field of this.fields) if (field.kind !== 'ids') { const text = this.text(field.name); if (text) context[field.name] = text; }
      return context;
    }

    /** True when the field now holds the value. */
    fill(name, value) {
      const control = this.control(name);
      if (!control) return false;
      // A site with its own widget can fill it here and call preventDefault().
      const event = new CustomEvent('huefold:autopilot-fill', { bubbles: true, cancelable: true, detail: { name, value } });
      if (!control.dispatchEvent(event)) return true;
      return Array.isArray(value) ? this.choose(name, control, value.map(item => String(item.id))) : this.write(control, value);
    }

    write(control, value) {
      const editor = control instanceof HTMLTextAreaElement ? window.HueFoldEditor?.get?.(control) : null;
      if (editor) return editor.setHTML(value);
      const tiny = this.tiny(control);
      if (tiny) { tiny.setContent(value); tiny.save(); return true; }
      const prototype = control instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
      Object.getOwnPropertyDescriptor(prototype, 'value').set.call(control, value);
      control.dispatchEvent(new Event('input', { bubbles: true }));
      control.dispatchEvent(new Event('change', { bubbles: true }));
      return control.value === value;
    }

    choose(name, control, wanted) {
      if (!(control instanceof HTMLSelectElement)) {
        for (const box of Array.from(this.form.elements).filter(node => node.name === `${name}[]`)) {
          if (box.checked !== wanted.includes(box.value)) box.click();
        }
      } else if (control.tomselect) {
        control.tomselect.setValue(wanted);
      } else if (window.jQuery && window.jQuery(control).data?.('select2')) {
        window.jQuery(control).val(wanted).trigger('change');
      } else if (control.closest('.choices')) {
        this.chooseInChoices(control.closest('.choices'), wanted);
      } else {
        for (const option of control.options) option.selected = wanted.includes(option.value);
        control.dispatchEvent(new Event('input', { bubbles: true }));
        control.dispatchEvent(new Event('change', { bubbles: true }));
      }
      const now = this.ids(name);
      return now.length === wanted.length && wanted.every(id => now.includes(id));
    }

    /** Choices.js keeps its own state and gives the page no handle, so press its own items. */
    chooseInChoices(root, wanted) {
      const press = node => node?.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
      const chosen = () => Array.from(root.querySelectorAll('.choices__list--multiple [data-item]'));
      for (const item of chosen()) if (!wanted.includes(item.dataset.value)) press(root.querySelector(`.choices__list--multiple [data-item][data-value="${CSS.escape(item.dataset.value)}"] [data-button]`));
      const have = chosen().map(item => item.dataset.value);
      for (const id of wanted) if (!have.includes(id)) press(root.querySelector(`.choices__list--dropdown [data-choice][data-value="${CSS.escape(id)}"]`));
    }
  }

  class Autopilot {
    constructor(root) {
      this.root = root;
      this.config = JSON.parse(root.dataset.config);
      this.fields = this.config.fields;
      this.site = new Form(root.closest('form') ?? document.querySelector(this.config.form), this.fields);
      this.box = root.querySelector('[data-hf-ap-box]');
      this.topic = root.querySelector('[data-hf-ap-topic]');
      this.part = name => root.querySelector(`[data-hf-ap-${name}]`);
      this.part('start').addEventListener('click', () => this.writeAll());
      this.part('task')?.addEventListener('change', () => this.showTask());
      this.part('check')?.addEventListener('click', () => this.check());
      // Enter in the panel must not send the site's form.
      root.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.target.closest('button, summary')) return;
        if (event.target === this.topic && event.shiftKey) return;
        event.preventDefault();
        if (event.target === this.topic) this.writeAll();
      });
      const present = this.fields.filter(field => this.site.control(field.name));
      for (const box of root.querySelectorAll('[data-hf-ap-field]')) if (!present.some(field => field.name === box.value)) box.closest('label').remove();
      this.fields = present;
      this.sparkles();
      this.setUpPicture();
      this.showTask();
      root.hidden = false;
    }

    task() { return this.part('task')?.value ?? 'write'; }

    /** Tone and length are for a new text; a translation needs a language and no topic. */
    showTask() {
      const task = this.task();
      for (const node of this.root.querySelectorAll('[data-hf-ap-for]')) node.hidden = !node.dataset.hfApFor.split(' ').includes(task);
      this.part('start').textContent = { write: 'Write article', rewrite: 'Improve', translate: 'Translate' }[task];
      const hint = task === 'rewrite' ? 'What should be better? (optional)' : 'What is the article about?';
      this.topic.placeholder = hint;
      this.topic.setAttribute('aria-label', hint);
    }

    chosen() { return Array.from(this.root.querySelectorAll('[data-hf-ap-field]:checked'), box => box.value); }

    brief(fields, extra = {}) {
      return {
        task: this.task(),
        language: this.task() === 'translate' ? this.part('language').value.trim() : null,
        topic: this.topic.value.trim(),
        tone: this.root.querySelector('[data-hf-ap-tone]').value,
        length: this.root.querySelector('[data-hf-ap-length]').value,
        fields,
        context: { ...this.site.context(), ...extra },
      };
    }

    async call(method, url, body) {
      let response;
      try {
        response = await fetch(url, {
          method,
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.config.token, 'X-Requested-With': 'XMLHttpRequest' },
          body: body ? JSON.stringify(body) : undefined,
        });
      } catch {
        throw Object.assign(new Error('The connection was lost.'), { retry: true });
      }
      const answer = await response.json().catch(() => ({}));
      if (response.ok && answer.data) return answer.data;
      const message = response.status === 419 ? 'This page is too old. Reload it and try again.' : answer.message || `The site answered with an error (${response.status}).`;
      throw Object.assign(new Error(message), { retry: response.status >= 500 });
    }

    /** Price → agreement → work. Resolves with the run, or null when the person stops. */
    flow(box, brief, what = {
      quote: this.config.quote,
      runs: this.config.runs,
      verb: { rewrite: 'Improve', translate: 'Translate' }[brief.task] ?? 'Write',
      busy: { rewrite: 'Improving… ', translate: 'Translating… ' }[brief.task] ?? 'Writing… ',
    }) {
      return new Promise(resolve => {
        const stop = () => { box.replaceChildren(); resolve(null); };
        const show = (...nodes) => box.replaceChildren(el('div', { class: 'hf-ap-card', role: 'status' }, ...nodes));
        const failed = (message, again) => show(el('p', { class: 'hf-ap-error' }, message), el('div', { class: 'hf-ap-actions' }, button('Try again', again, 'is-primary'), button('Close', stop)));

        const price = async () => {
          show(el('p', { class: 'hf-ap-busy' }, 'Checking the price…'));
          try {
            const quote = await this.call('POST', what.quote, brief);
            const enough = quote.credits === null || quote.available === null || quote.available >= quote.credits;
            const go = button(what.verb, () => write(newKey()), 'is-primary');
            go.disabled = !enough;
            show(
              quote.credits === null
                ? el('p', {}, el('strong', {}, 'No AI credits.'), ' HueFold makes a design from your template and exports it, by the rules of your HueFold plan.')
                : el('p', {}, el('strong', {}, `Up to ${quote.credits} HueFold credit${quote.credits === 1 ? '' : 's'}`), quote.available === null ? '' : ` of the ${quote.available} you have.`, quote.parts > 1 ? ` The article is worked on in ${quote.parts} parts.` : '', enough ? '' : ' That is not enough.'),
              el('div', { class: 'hf-ap-actions' }, go, button('Cancel', stop)),
            );
            if (enough) go.focus();
          } catch (error) { failed(error.message, price); }
        };

        const write = async key => {
          const clock = el('span', {}, '');
          show(el('p', { class: 'hf-ap-busy' }, what.busy, clock));
          const started = Date.now();
          let run = null;
          const timer = setInterval(() => {
            const parts = run?.progress?.total > 1 ? `part ${Math.min(run.progress.done + 1, run.progress.total)} of ${run.progress.total}, ` : '';
            clock.textContent = `${parts}${Math.round((Date.now() - started) / 1000)} s`;
          }, 1000);
          try {
            run = await this.call('POST', what.runs, { ...brief, key });
            await this.follow(run, box, latest => { run = latest; }, what.runs);
          } catch (error) {
            clearInterval(timer);
            // The same key asks for the same run, so trying again after a lost connection is not paid twice.
            failed(error.message, () => (error.retry ? write(key) : price()));
            return;
          }
          clearInterval(timer);
          if (run.status === 'completed') { box.replaceChildren(); resolve(run); }
          else if (run.status === 'failed') failed(run.error, price);
          else failed('HueFold is still working on it. Check again in a moment.', () => write(key));
        };

        price();
      });
    }

    async follow(run, box, update, address) {
      let misses = 0;
      let since = Date.now();
      while (run.status === 'processing' && Date.now() - since < PATIENCE_MS && box.isConnected) {
        // A finished part means the next one can start at once.
        if (!run.advanced) await wait(POLL_MS);
        try {
          const before = run.progress?.done ?? 0;
          run = await this.call('GET', `${address}/${run.id}`);
          misses = 0;
          run.advanced = (run.progress?.done ?? 0) > before;
          if (run.advanced) since = Date.now();
          update(run);
        } catch (error) { if (!error.retry || ++misses > 5) throw error; }
      }
    }

    async writeAll() {
      const task = this.task();
      const now = this.site.context();
      const fields = this.chosen().filter(name => {
        const field = this.fields.find(one => one.name === name);
        return task === 'write' || (field.kind !== 'ids' && now[name]);
      });
      if (task === 'translate' && !this.part('language').value.trim()) { this.part('language').focus(); this.note('Type the language to translate into.'); return; }
      if (task !== 'write' && !fields.length) { this.note('There is no text to change yet in the fields you chose.'); return; }
      if (!this.topic.value.trim() && !Object.keys(this.site.context()).length) { this.topic.focus(); this.note('Type a topic first.'); return; }
      if (!fields.length) { this.note('Choose at least one field.'); return; }
      const start = this.root.querySelector('[data-hf-ap-start]');
      start.disabled = true;
      const brief = this.brief(fields);
      const run = await this.flow(this.box, brief);
      start.disabled = false;
      if (run) this.review(this.box, run, brief);
    }

    note(text) { this.box.replaceChildren(el('p', { class: 'hf-ap-card hf-ap-error', role: 'status' }, text)); }

    review(box, run, brief) {
      const rows = [];
      for (const field of this.fields) if (run.fields[field.name]) rows.push(this.row(field, run.fields[field.name], rows, brief));
      const missing = this.fields.filter(field => run.missing.includes(field.name)).map(field => field.label);
      const heading = el('h3', { tabindex: '-1' }, 'Check what HueFold wrote');
      const use = button('Use ticked fields', () => {
        const picked = rows.filter(row => row.tick.checked);
        if (picked.length) this.apply(box, picked);
      }, 'is-primary');
      const count = () => { const n = rows.filter(row => row.tick.checked).length; use.disabled = n === 0; use.textContent = n === 1 ? 'Use 1 ticked field' : `Use ${n} ticked fields`; };
      for (const row of rows) row.tick.addEventListener('change', count);
      count();
      box.replaceChildren(el('div', { class: 'hf-ap-card' },
        heading,
        el('p', { class: 'hf-ap-hint' }, `${brief.task === 'write' ? 'Fields that already have something in them are not ticked.' : 'Ticked fields replace what is in the form now. The slug is not ticked, because it changes the address.'} ${run.credits_used ?? 0} ${run.credits_used === 1 ? 'credit' : 'credits'} used.`),
        ...(run.notes ?? []).map(note => el('p', { class: 'hf-ap-hint' }, note)),
        ...rows.map(row => row.node),
        missing.length ? el('p', { class: 'hf-ap-hint' }, `Nothing suggested for: ${missing.join(', ')}.`) : null,
        el('div', { class: 'hf-ap-actions' }, use, button('Discard', () => box.replaceChildren())),
      ));
      heading.focus();
    }

    /** `rows`: the whole review, so another version of one field fits what was written for the others. */
    row(field, answer, rows, brief) {
      const now = this.site.text(field.name);
      const row = { field, value: answer.options[0], tick: el('input', { type: 'checkbox', 'aria-label': `Use ${field.label}` }) };
      // Improving or translating is asked for, to replace what is there; a new text never replaces by itself.
      row.tick.checked = now === '' || (brief.task !== 'write' && field.type !== 'slug');
      const fresh = el('div', { class: 'hf-ap-new' });
      const paint = options => { row.value = options[0]; fresh.replaceChildren(this.preview(field, options, value => { row.value = value; }, brief.task !== 'write')); };
      paint(answer.options);
      const again = el('div', {});
      const retry = button('Another version', async () => {
        retry.disabled = true;
        const written = {};
        for (const other of rows) if (other !== row && other.field.kind !== 'ids') written[other.field.name] = other.value;
        const run = await this.flow(again, { ...brief, fields: [field.name], context: { ...this.site.context(), ...written } });
        retry.disabled = false;
        if (run?.fields[field.name]) paint(run.fields[field.name].options);
      }, 'is-quiet');
      row.node = el('section', { class: 'hf-ap-row' },
        el('div', { class: 'hf-ap-row-head' }, el('label', {}, row.tick, el('strong', {}, field.label)), field.type === 'slug' ? null : retry),
        now ? el('div', { class: 'hf-ap-old' }, el('span', { class: 'hf-ap-tag' }, 'Now'), this.old(field, now)) : null,
        fresh, again,
      );
      return row;
    }

    old(field, text) {
      return field.kind === 'html' ? el('span', {}, `${words(text)} words`) : el('span', {}, text);
    }

    preview(field, options, pick, hasOld = false) {
      if (field.kind === 'ids') return el('p', {}, options[0].map(item => item.label).join(', '));
      if (field.kind === 'html' && hasOld) {
        // It has the article's own pictures and embeds in it, so it is shown where no script can run.
        const page = `<style>body{font:14px/1.6 system-ui,sans-serif;margin:14px;color:#111827}img,video,iframe,table{max-width:100%}</style>${options[0]}`;
        return el('div', {}, el('p', { class: 'hf-ap-hint' }, `${words(options[0])} words`), el('iframe', { class: 'hf-ap-article hf-ap-frame', sandbox: true, srcdoc: page, title: `New ${field.label}` }));
      }
      if (field.kind === 'html') {
        const body = el('div', { class: 'hf-ap-article', tabindex: '0', role: 'region', 'aria-label': `New ${field.label}` });
        // Cleaned on the server: a few tags, no attributes.
        body.innerHTML = options[0];
        return el('div', {}, el('p', { class: 'hf-ap-hint' }, `${words(options[0])} words`), body);
      }
      if (options.length === 1) return el('p', {}, options[0]);
      const group = `hf-ap-${newKey()}`;
      return el('div', { class: 'hf-ap-choices' }, ...options.map((option, index) => {
        const radio = el('input', { type: 'radio', name: group, form: 'hf-ap-none' });
        radio.checked = index === 0;
        radio.addEventListener('change', () => pick(option));
        return el('label', {}, radio, el('span', {}, option));
      }));
    }

    apply(box, rows) {
      // A slug goes last: many forms remake it when the title changes.
      const ordered = [...rows].sort((a, b) => (a.field.type === 'slug') - (b.field.type === 'slug'));
      const picked = new Set(ordered.map(row => row.field.name));
      const keep = this.fields.filter(field => field.kind === 'text' && !picked.has(field.name)).map(field => [field.name, this.site.text(field.name)]).filter(([, text]) => text);
      const failed = ordered.filter(row => !this.site.fill(row.field.name, row.value));
      // What was not ticked stays as it was, also when the site's own script reacted to a change.
      for (const [name, text] of keep) if (this.site.text(name) !== text) this.site.fill(name, text);
      const done = ordered.length - failed.length;
      const message = el('p', { tabindex: '-1' }, el('strong', {}, `${done} field${done === 1 ? '' : 's'} filled.`), ' Nothing is saved yet. Check the facts, then save the article yourself.');
      box.replaceChildren(el('div', { class: 'hf-ap-card', role: 'status' }, message,
        failed.length ? el('p', { class: 'hf-ap-error' }, `Could not fill: ${failed.map(row => row.field.label).join(', ')}. Copy these by hand.`) : null,
        ...failed.map(row => el('p', { class: 'hf-ap-copy' }, el('strong', {}, `${row.field.label}: `), row.field.kind === 'ids' ? row.value.map(item => item.label).join(', ') : row.value)),
      ));
      message.focus();
    }

    /** HueFold's content checks on what the form holds now, saved or not. */
    async check() {
      const check = this.part('check');
      check.disabled = true;
      this.box.replaceChildren(el('div', { class: 'hf-ap-card', role: 'status' }, el('p', { class: 'hf-ap-busy' }, 'Checking the article…')));
      try {
        const report = await this.call('POST', this.config.check, { context: this.site.context() });
        const names = { pass: 'Good', warn: 'Look at this', warning: 'Look at this', fail: 'Fix this' };
        const heading = el('h3', { tabindex: '-1' }, 'Article check');
        this.box.replaceChildren(el('div', { class: 'hf-ap-card' }, heading,
          ...report.checks.map(one => el('section', { class: 'hf-ap-row' },
            el('p', {}, el('span', { class: `hf-ap-tag is-${one.status}` }, names[one.status] ?? 'Note'), el('strong', {}, one.label)),
            el('p', {}, one.summary),
            one.notes.length ? el('ul', {}, ...one.notes.map(note => el('li', {}, note))) : null,
          )),
          el('div', { class: 'hf-ap-actions' }, button('Close', () => this.box.replaceChildren())),
        ));
        heading.focus();
      } catch (error) { this.note(error.message); }
      check.disabled = false;
    }

    /** The picture part: only when the form has the file input that the site named. */
    setUpPicture() {
      const section = this.part('picture');
      if (!section) return;
      this.file = Array.from(this.site.form.elements).find(node => node.type === 'file' && node.name === this.config.picture.field);
      if (!this.file) { section.remove(); return; }
      this.pictureBox = this.part('picture-box');
      this.part('picture-ai').addEventListener('click', () => this.makePicture('ai'));
      this.part('picture-template')?.addEventListener('click', () => this.makePicture('template'));
    }

    async makePicture(source, picture = null) {
      const context = this.site.context();
      for (const field of this.fields) if (field.kind === 'html') delete context[field.name];
      const run = await this.flow(this.pictureBox, { source, picture, topic: this.topic.value.trim(), describe: this.part('describe').value.trim(), context }, {
        quote: `${this.config.pictures}/quote`, runs: this.config.pictures, verb: 'Make picture', busy: 'Making the picture… ',
      });
      if (run) this.showPicture(run, source);
    }

    async showPicture(run, source) {
      const box = this.pictureBox;
      const show = (...nodes) => box.replaceChildren(el('div', { class: 'hf-ap-card', role: 'status' }, ...nodes));
      const failed = (message, again) => show(el('p', { class: 'hf-ap-error' }, message), el('div', { class: 'hf-ap-actions' }, button('Try again', again, 'is-primary'), button('Close', () => box.replaceChildren())));
      show(el('p', { class: 'hf-ap-busy' }, 'Loading the picture…'));
      let blob;
      try {
        const response = await fetch(run.file, { credentials: 'same-origin', headers: { Accept: 'image/*, application/json' } });
        if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message || 'The picture could not be loaded.');
        blob = await response.blob();
      } catch (error) { failed(error.message, () => this.showPicture(run, source)); return; }

      const address = URL.createObjectURL(blob);
      const refresh = async () => {
        show(el('p', { class: 'hf-ap-busy' }, 'Exporting the design again…'));
        try {
          let latest = await this.call('POST', `${this.config.pictures}/${run.id}/again`);
          await this.follow(latest, box, newer => { latest = newer; }, this.config.pictures);
          if (latest.status === 'completed') this.showPicture(latest, source);
          else failed(latest.error || 'HueFold is still working on it.', refresh);
        } catch (error) { failed(error.message, refresh); }
      };
      show(
        el('img', { class: 'hf-ap-picture', src: address, alt: 'New thumbnail' }),
        run.customize ? el('p', { class: 'hf-ap-hint' }, 'Change it in HueFold, then press Refresh thumbnail to get the new version. You need to be signed in to HueFold with access to this workspace.') : null,
        el('div', { class: 'hf-ap-actions' },
          button('Use this picture', () => this.usePicture(blob), 'is-primary'),
          run.customize ? el('a', { class: 'hf-ap-button', href: run.customize, target: '_blank', rel: 'noopener' }, 'Customize in HueFold') : null,
          run.customize ? button('Refresh thumbnail', refresh) : null,
          source === 'ai' && this.config.picture.template_picture ? button('Put it in my HueFold template', () => this.makePicture('template', run.id)) : null,
          button('Discard', () => box.replaceChildren()),
        ),
      );
    }

    /** Into the form's own file input, as if the person had chosen the file. */
    usePicture(blob) {
      const slug = this.fields.find(field => field.type === 'slug');
      const type = { 'image/png': 'png', 'image/webp': 'webp' }[blob.type] ?? 'jpg';
      const file = new File([blob], `${(slug && this.site.text(slug.name)) || 'thumbnail'}.${type}`, { type: blob.type });
      const event = new CustomEvent('huefold:autopilot-fill', { bubbles: true, cancelable: true, detail: { name: this.config.picture.field, value: file } });
      let done = !this.file.dispatchEvent(event);
      if (!done) {
        const files = new DataTransfer();
        files.items.add(file);
        this.file.files = files.files;
        this.file.dispatchEvent(new Event('input', { bubbles: true }));
        this.file.dispatchEvent(new Event('change', { bubbles: true }));
        done = this.file.files.length === 1;
      }
      const message = el('p', { tabindex: '-1', class: done ? false : 'hf-ap-error' }, done ? 'The picture is in the form. Nothing is saved yet.' : 'The picture could not be put into the form. Save it from here and choose it yourself.');
      this.pictureBox.firstElementChild?.append(message);
      message.focus();
    }

    /** A small button by each field that writes just that field. */
    sparkles() {
      for (const field of this.fields) {
        if (field.type === 'slug') continue;
        const control = this.site.control(field.name);
        const label = control.labels?.[0] ?? (control.id ? this.site.form.querySelector(`label[for="${CSS.escape(control.id)}"]`) : null);
        const box = el('div', { class: 'hf-ap hf-ap-inline', 'data-theme': this.root.dataset.theme });
        const spark = el('button', { type: 'button', class: 'hf-ap-spark', 'aria-label': `Write ${field.label} with HueFold`, title: `Write ${field.label} with HueFold` }, '✨');
        spark.addEventListener('click', async () => {
          if (!this.topic.value.trim() && !Object.keys(this.site.context()).length) { this.root.scrollIntoView({ block: 'center' }); this.topic.focus(); this.note('Type a topic first.'); return; }
          spark.disabled = true;
          const brief = { ...this.brief([field.name]), task: 'write', language: null };
          const run = await this.flow(box, brief);
          spark.disabled = false;
          if (run) this.review(box, run, brief);
        });
        const place = el('div', { class: 'hf-ap hf-ap-place', 'data-theme': this.root.dataset.theme }, spark);
        if (label) label.after(place, box); else control.before(place, box);
      }
    }
  }

  const start = () => {
    for (const root of document.querySelectorAll('[data-huefold-autopilot]:not([data-ready])')) {
      root.dataset.ready = 'true';
      try { root.huefoldAutopilot = new Autopilot(root); } catch (error) { console.error('[HueFold Autopilot]', error); }
    }
  };
  window.HueFoldAutopilot = { start };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})();
