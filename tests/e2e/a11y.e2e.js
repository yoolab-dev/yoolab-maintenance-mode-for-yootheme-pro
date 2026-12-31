// What a visitor of a closed site gets, for the keyboard and for assistive technology. The plugin answers every address
// with one page: the page the owner chose, drawn by the theme, by default without the site around it. a11y.sh runs this once
// per state of the site; VIEWS says what to open and what the answer must be. Each view is looked at on a desktop and on a phone.
//   measure: the chosen page at its own address while the site is open. What is wrong there is the theme's or the content's:
//            it is told (note), and it is what the closed site is compared with.
//   closed:  the closed site. Status and headers as asked; the language, title, headings and main landmark of the measure;
//            Tab reaches the same elements of the page, with the header and footer hidden nothing of the site, with them
//            kept the whole walk of the measure; the focus shows; axe finds nothing that it does not find in the measure
//            (a finding is named by its rule and its HTML).
//   broken:  the plugin itself fails while the site is closed. The answer is WordPress's error page with the plugin's
//            sentence, or Joomla's own offline screen. Status and headers are checked; what axe finds there is told, and on
//            WordPress's page nothing may come on top of what is known.
// a11y.sh fills SITE, WANTED, VIEWS_JSON and BEFORE_JSON; axe-core is the file axe.min.js beside the runner.
async main => {
  const site = 'SITE', views = VIEWS_JSON, before = BEFORE_JSON;
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const results = [], notes = [], seen = {}, dropped = [];
  const check = (name, pass, detail = '') => results.push({ name: `${site} ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  check('runs in WANTED', (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === 'WANTED', agent);
  const until = (page, timeout, test, value) => page.waitForFunction(test, value, { timeout, polling: 20 }).then(() => true, () => false);

  // A new visitor: no cookie, axe-core in the page. Not as a script element: a Content-Security-Policy does not stop this.
  async function open(viewport, url) {
    const context = await browser.newContext({ viewport });
    // Chrome gives up waiting requests when a network address appears or disappears on this machine: such a run is void (a11y.sh).
    context.on('requestfailed', request => {
      if (request.failure()?.errorText === 'net::ERR_NETWORK_CHANGED' && request.url().startsWith('http://localhost:')) dropped.push(request.url());
    });
    await context.addInitScript({ path: 'axe.min.js' });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    const response = await page.goto(url, { waitUntil: 'load' });
    // UIkit sets its elements up over some frames: finished is the page that has not changed for a tenth of a second.
    await page.evaluate(() => new Promise(done => {
      const finish = () => { observer.disconnect(); done(); };
      const observer = new MutationObserver(() => { clearTimeout(quiet); quiet = setTimeout(finish, 100); });
      let quiet = setTimeout(finish, 100);
      observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
      setTimeout(finish, 3000);
    }));
    return { context, page, errors, status: response.status(), headers: response.headers() };
  }

  // What the page says about itself. Headings and landmarks count when they can be seen.
  const facts = page => page.evaluate(() => {
    const visible = el => el.checkVisibility({ visibilityProperty: true }) && el.getBoundingClientRect().width > 0;
    const mains = [...document.querySelectorAll('main, [role="main"]')];
    const inMain = el => mains.some(m => m.contains(el));
    const text = el => el.textContent.trim().replace(/\s+/g, ' ').slice(0, 60);
    const around = 'header, nav, footer, aside, [role="banner"], [role="navigation"], [role="contentinfo"], [role="complementary"], [role="search"]';
    return {
      lang: document.documentElement.lang, title: document.title, mains: mains.length,
      h1: [...document.querySelectorAll('h1')].filter(visible).map(text),
      headings: [...document.querySelectorAll('h1, h2, h3, h4, h5, h6')].filter(h => visible(h) && inMain(h)).map(h => `${h.localName}: ${text(h)}`),
      around: [...document.querySelectorAll(around)].filter(el => visible(el) && !inMain(el)).map(el => el.localName + (el.id ? `#${el.id}` : '')),
      text: document.body.innerText.trim().replace(/\s+/g, ' ').slice(0, 200),
    };
  });

  // The element that has the focus: its number on this page, what it is, where it is, how it looks.
  const focused = page => page.evaluate(() => {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    const stops = window.e2eStops ??= [];
    const n = stops.includes(el) ? stops.indexOf(el) : stops.push(el) - 1;
    const style = getComputedStyle(el), box = el.getBoundingClientRect(), href = el.getAttribute('href') ?? '';
    window.e2eLook ??= e => { const s = getComputedStyle(e); return [s.outlineStyle, s.outlineWidth, s.outlineColor, s.borderTopColor, s.borderBottomColor, s.boxShadow, s.backgroundColor, s.color, s.textDecorationLine].join(' '); };
    return {
      n, tag: el.localName, href, name: (el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').slice(0, 40),
      inMain: !!el.closest('main, [role="main"]'),
      here: href.startsWith('#') && href.length > 1 && !!document.getElementById(href.slice(1)), // a link to a place on this page, as "Skip to main content"
      seen: box.width > 0 && box.height > 0 && el.checkVisibility({ opacityProperty: true, visibilityProperty: true }),
      ring: style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0, look: window.e2eLook(el),
    };
  });
  const what = s => `${s.tag} "${s.name}"${s.href && ` ${s.href}`}`;
  const plain = stops => stops.map(({ tag, name, href }) => ({ tag, name, href }));

  // Tab, on a page that was just loaded, until the focus leaves the page or is back at the first element. The focus shows
  // on an element when it has an outline there, or when it looks different from the same element without the focus.
  async function walk(page) {
    const stops = [];
    let end = 'no end after 100 elements';
    while (stops.length < 100) {
      await page.keyboard.press('Tab');
      await until(page, 500, n => (window.e2eStops ?? [])[n] !== document.activeElement, stops.at(-1)?.n ?? -1); // Firefox moves the focus a moment after the key
      let stop = await focused(page);
      if (!stop || stop.n === stops[0]?.n) { end = ''; break; }
      if (stops.some(s => s.n === stop.n)) { end = `after ${what(stops.at(-1))} the focus is on ${what(stop)} again`; break; }
      if (!stop.ring) { await page.waitForTimeout(150); stop = await focused(page); } // a colour that changes takes a moment
      stops.push(stop);
    }
    await page.evaluate(() => document.activeElement?.blur());
    await page.waitForTimeout(150);
    const rest = await page.evaluate(() => (window.e2eStops ?? []).map(el => window.e2eLook(el)));
    for (const stop of stops) stop.shown = stop.seen && (stop.ring || stop.look !== rest[stop.n]);
    return { stops, end };
  }

  // axe-core, every rule.
  const audit = page => page.evaluate(async () => {
    const found = await window.axe.run(document, { resultTypes: ['violations'] });
    return {
      rules: found.passes.length + found.violations.length,
      violations: found.violations.flatMap(v => v.nodes.map(node => ({ rule: v.id, impact: v.impact, html: node.html.replace(/\s+/g, ' ').slice(0, 140) }))),
    };
  });
  const alike = (now, was) => JSON.stringify(now) === JSON.stringify(was);
  const added = (now, was) => now.filter(v => !was.some(w => w.rule === v.rule && w.html === v.html));
  const told = list => list.map(v => `${v.rule} (${v.impact}): ${v.html}`);

  for (const view of views) {
    for (const [size, viewport] of Object.entries(sizes)) {
      const name = `${view.name}, ${size}`, was = before?.[view.key]?.[size];
      const { context, page, errors, status, headers } = await open(viewport, view.url);
      const page_ = await facts(page);
      const { stops, end } = await walk(page);
      const found = await audit(page);
      const own = stops.filter(s => s.inMain), unseen = stops.filter(s => !s.shown);
      check(`${name}: answers ${view.status}`, status === view.status, status);
      check(`${name}: axe looked at the page`, found.rules > 0, found.rules);
      check(`${name}: the walk with Tab has an end, nothing holds the focus`, end === '', end);
      check(`${name}: no script error`, errors.length === 0, errors);
      check(`${name}: the page names its language and has a title`, page_.lang !== '' && page_.title.trim() !== '', { lang: page_.lang, title: page_.title });
      if (view.role !== 'measure') {
        if (view.retry !== undefined) check(`${name}: Retry-After ${view.retry ?? 'is not sent'}`, (headers['retry-after'] ?? null) === view.retry, headers['retry-after'] ?? 'not sent');
        if (view.noindex !== undefined) check(`${name}: search engines are ${view.noindex ? 'told to keep it out (X-Robots-Tag: noindex)' : 'not told anything'}`, (headers['x-robots-tag'] ?? '').includes('noindex') === view.noindex, headers['x-robots-tag'] ?? 'not sent');
      }
      if (view.role === 'measure') {
        check(`${name}: one main landmark`, page_.mains === 1, page_.mains);
        // Without a site around the page, the closed site would have nothing to hide. On a phone the menu is folded away.
        if (size === 'desktop') check(`${name}: the site around the page has elements that Tab reaches`, stops.some(s => !s.inMain && !s.here), stops.map(what));
        if (page_.h1.length !== 1) notes.push(`${name}: the theme or the content, ${page_.h1.length} h1: ${page_.h1.join(', ')}`);
        const rules = {};
        for (const v of found.violations) rules[v.rule] = { ...v, times: (rules[v.rule]?.times ?? 0) + 1 };
        for (const v of Object.values(rules)) notes.push(`${name}: the theme or the content, axe ${v.rule} (${v.impact}), ${v.times} times, the last ${v.html}`);
        for (const s of unseen) notes.push(`${name}: the theme or the content, the focus does not show on ${what(s)}`);
        (seen[view.key] ??= {})[size] = { lang: page_.lang, title: page_.title, h1: page_.h1, headings: page_.headings, own: plain(own), all: plain(stops), around: page_.around, unseen: plain(unseen), violations: found.violations.map(({ rule, html }) => ({ rule, html })) };
      } else if (view.role === 'closed') {
        const more = added(found.violations, was.violations);
        const fresh = unseen.filter(s => !was.unseen.some(w => alike(w, plain([s])[0])));
        check(`${name}: the language of the page at its own address (${was.lang})`, page_.lang === was.lang, page_.lang);
        check(`${name}: the title of the page at its own address`, page_.title === was.title, { now: page_.title, 'at its own address': was.title });
        check(`${name}: one main landmark, the h1 of the page at its own address`, page_.mains === 1 && page_.h1.length > 0 && alike(page_.h1, was.h1), { main: page_.mains, h1: page_.h1, 'at its own address': was.h1 });
        check(`${name}: the headings of the page as at its own address`, page_.headings.length > 0 && alike(page_.headings, was.headings), { now: page_.headings, 'at its own address': was.headings });
        const kept = was.own.filter(s => !(view.without ?? []).includes(s.name)); // taken away on purpose, a11y.sh says why
        check(`${name}: Tab reaches the elements of the page as at its own address`, alike(plain(own), kept), { now: own.map(what), 'at its own address': kept.map(what) });
        if (view.chrome === 'hidden') {
          check(`${name}: nothing of the site around the page`, page_.around.length === 0, page_.around);
          check(`${name}: beside the page, Tab reaches only links to places on it`, stops.every(s => s.inMain || s.here), stops.filter(s => !s.inMain && !s.here).map(what));
        } else {
          check(`${name}: the site is around the page as at its own address`, alike(page_.around, was.around), { now: page_.around, 'at its own address': was.around });
          check(`${name}: Tab reaches the same elements in the same order as at the page's own address`, alike(plain(stops), was.all), { now: stops.map(what), 'at its own address': was.all.map(what) });
        }
        check(`${name}: the focus shows on each element`, fresh.length === 0, fresh.map(what));
        check(`${name}: nothing more for axe than at its own address`, more.length === 0, told(more));
      } else {
        if (view.says) check(`${name}: says "${view.says}"`, page_.text.includes(view.says), page_.text);
        if (view.known) {
          const more = found.violations.filter(v => !view.known.includes(v.rule));
          check(`${name}: Tab reaches nothing of the site`, stops.length === 0, stops.map(what));
          check(`${name}: nothing more for axe than what is known of ${view.whose} (${view.known.join(', ')})`, more.length === 0, told(more));
        }
        if (size === 'desktop') {
          notes.push(`${name}: ${view.whose}, title "${page_.title}", language ${page_.lang || 'none'}, headings ${page_.h1.length ? page_.h1.join(', ') : 'none'}, main landmarks ${page_.mains}, Tab stops ${stops.length}, Retry-After ${headers['retry-after'] ?? 'not sent'}, X-Robots-Tag ${headers['x-robots-tag'] ?? 'not sent'}`);
          for (const v of found.violations) notes.push(`${name}: ${view.whose}, axe ${v.rule} (${v.impact}): ${v.html}`);
        }
      }
      await context.close();
    }
  }
  return JSON.stringify({ results, notes, seen, dropped });
}
