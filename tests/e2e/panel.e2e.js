// "Settings > Maintenance Mode" in YOOtheme's customizer, for someone who works with the keyboard or a screen reader.
// YOOtheme draws the panel from the fields the plugin describes; what the plugin answers for is that every control has a
// name a screen reader can say, shows what is stored, and comes and goes with the mode. The colours and the focus ring are
// YOOtheme's, the plugin sets none: what axe says about colours, and a control on which the focus does not show, is told
// in a note and not judged.
// a11y.sh fills SITE, WANTED, LOGIN_JSON (the sign-in form), CUSTOMIZER and STORED_JSON (the settings it wrote);
// axe-core is the file axe.min.js beside the runner.
async page => {
  const site = 'SITE', login = LOGIN_JSON, stored = STORED_JSON;
  const results = [], notes = [], dropped = [];
  const check = (name, pass, detail = '') => results.push({ name: `${site} panel: ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail) });
  const agent = await page.evaluate(() => navigator.userAgent);
  check('runs in WANTED', (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === 'WANTED', agent);
  // Chrome gives up waiting requests when a network address appears or disappears on this machine: such a run is void (a11y.sh).
  page.context().on('requestfailed', request => {
    if (request.failure()?.errorText === 'net::ERR_NETWORK_CHANGED' && request.url().startsWith('http://localhost:')) dropped.push(request.url());
  });
  const done = () => JSON.stringify({ results, notes, dropped });

  // WordPress puts the focus into the user field 200 ms after its login page was read. A fill that is under way at that
  // moment types into that field, and the form, with an empty password, is not sent. So: fill until both fields hold their text.
  await page.goto(login.url, { timeout: 60000 });
  for (let filled = false, tries = 0; !filled && tries < 5; tries++) {
    await page.fill(login.user, login.name);
    await page.fill(login.password, login.text);
    filled = await page.evaluate(l => document.querySelector(l.user).value === l.name && document.querySelector(l.password).value === l.text, login);
  }
  await page.click(login.button);
  const signedIn = await page.waitForFunction(button => !document.querySelector(button) && document.readyState !== 'loading', login.button, { timeout: 30000 }).then(() => true, () => false);
  check('the administrator is signed in', signedIn, page.url());
  if (!signedIn) return done();

  await page.goto('CUSTOMIZER', { timeout: 60000 });
  const opened = await page.waitForFunction(() => typeof window.yootheme?.http === 'function' && document.readyState === 'complete', null, { timeout: 30000 }).then(() => true, () => false);
  check('the customizer opens', opened, page.url());
  if (!opened) return done();
  for (const name of ['Settings', 'Maintenance Mode']) await page.getByRole('link', { name, exact: true }).first().click({ timeout: 15000 });
  const there = await page.waitForFunction(() => [...document.querySelectorAll('.yo-sidebar-fields')].some(p => p.textContent.includes('Show the header and footer')), null, { timeout: 15000 }).then(() => true, () => false);
  check('Settings > Maintenance Mode opens', there, 'no panel with the plugin\'s fields');
  if (!there) return done();

  // The panel's controls in their order: what a screen reader calls each one, what it shows, whether it is there.
  const controls = () => page.evaluate(() => {
    const panel = window.e2ePanel = [...document.querySelectorAll('.yo-sidebar-fields')].find(p => p.textContent.includes('Show the header and footer'));
    const clean = text => (text ?? '').trim().replace(/\s+/g, ' ');
    const name = el => clean(el.getAttribute('aria-labelledby')?.split(/\s+/).map(id => document.getElementById(id)?.textContent ?? '').join(' '))
      || clean(el.getAttribute('aria-label')) || clean(el.id && document.querySelector(`label[for="${el.id}"]`)?.textContent) || clean(el.closest('label')?.textContent) || clean(el.getAttribute('title'));
    return [...panel.querySelectorAll('input, select, textarea, button')].map(el => ({
      kind: el.localName === 'input' ? el.type : el.localName, name: name(el), heading: clean(el.closest('.yo-sidebar-fields > *')?.querySelector('h3')?.textContent),
      state: el.type === 'checkbox' ? el.checked : el.value, shown: el.checkVisibility(), wrong: el.classList.contains('uk-form-danger'),
    }));
  });
  const names = list => list.map(c => `${c.kind} "${c.name}"`);
  const wordpress = stored.cms === 'wordpress';
  const wanted = [...(wordpress ? ['checkbox "Close the site to visitors"'] : []), 'select "Mode"', `select "${wordpress ? 'Page' : 'Article'}"`, 'select "Expected return"',
    'checkbox "Let search engines index the home page"', 'checkbox "Show the header and footer"'];
  const heading = await page.evaluate(() => [...document.querySelectorAll('h2')].filter(h => h.checkVisibility()).map(h => h.textContent.trim()));
  check('it has the heading "Maintenance Mode"', heading.includes('Maintenance Mode'), heading);
  let now = await controls();
  check('every control has a name that a screen reader says, the one written beside it', JSON.stringify(names(now)) === JSON.stringify(wanted), { now: names(now), wanted });

  // What is stored: coming soon, the chosen page, indexing allowed, header and footer shown (WordPress: the site open).
  const by = (list, text) => list.find(c => c.name === text || c.heading === text) ?? {};
  const shows = list => ({ ...(wordpress ? { enabled: by(list, 'Status').state } : {}), mode: by(list, 'Mode').state, page: by(list, wordpress ? 'Page' : 'Article').state,
    index: by(list, 'Search engines').state, show_chrome: by(list, 'Layout').state });
  const { cms, retry_after: retry, ...settings } = stored;
  check('the controls show the stored settings', JSON.stringify(shows(now)) === JSON.stringify(settings), { now: shows(now), stored: settings });
  check('the stored page is not marked as wrong', by(now, wordpress ? 'Page' : 'Article').wrong === false, by(now, wordpress ? 'Page' : 'Article'));
  const there_ = list => list.filter(c => c.shown).map(c => c.heading);
  check('coming soon: the search engines field is there, the expected return is not', there_(now).includes('Search engines') && !there_(now).includes('Expected return'), there_(now));
  await page.evaluate(() => { const select = window.e2ePanel.querySelectorAll('select')[0]; select.value = 'maintenance'; select.dispatchEvent(new Event('change', { bubbles: true })); });
  await page.waitForTimeout(200);
  now = await controls();
  check('maintenance: the expected return is there with the stored time, the search engines field is not', there_(now).includes('Expected return') && !there_(now).includes('Search engines') && by(now, 'Expected return').state === retry,
    { there: there_(now), 'expected return': by(now, 'Expected return').state });

  // The keyboard: Tab goes through the controls that are there, in their order, and the link to the preview; Space sets a checkbox.
  const where = () => page.evaluate(() => {
    const el = document.activeElement, clean = text => (text ?? '').trim().replace(/\s+/g, ' ');
    if (!el || !window.e2ePanel.contains(el)) return null;
    window.e2eLook ??= e => { const s = getComputedStyle(e); return [s.outlineStyle, s.outlineWidth, s.outlineColor, s.borderTopColor, s.borderBottomColor, s.boxShadow, s.backgroundColor, s.color, s.textDecorationLine].join(' '); };
    (window.e2eStops ??= []).push(el);
    const style = getComputedStyle(el);
    return { name: el.localName === 'a' ? clean(el.textContent) : clean(el.closest('.yo-sidebar-fields > *')?.querySelector('h3')?.textContent), look: window.e2eLook(el), ring: style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0 };
  });
  await page.evaluate(() => window.e2ePanel.querySelector('input, select').focus());
  const stops = [];
  for (let stop = await where(); stop && stops.length < 12; stop = await where()) {
    stops.push(stop);
    await page.keyboard.press('Tab');
    await page.waitForTimeout(150); // Firefox moves the focus a moment after the key; a colour that changes takes a moment
  }
  const walk = [...(wordpress ? ['Status'] : []), 'Mode', wordpress ? 'Page' : 'Article', 'Preview as visitors see it', 'Expected return', 'Layout'];
  check('Tab goes through the controls that are there, in their order', JSON.stringify(stops.map(s => s.name)) === JSON.stringify(walk), { now: stops.map(s => s.name), wanted: walk });
  await page.evaluate(() => document.activeElement?.blur());
  await page.waitForTimeout(150);
  const rest = await page.evaluate(() => (window.e2eStops ?? []).map(el => window.e2eLook(el)));
  const unseen = stops.filter((s, n) => !s.ring && s.look === rest[n]).map(s => s.name);
  if (unseen.length) notes.push(`panel: YOOtheme's customizer shows no focus on: ${unseen.join(', ')}`);
  const box = await page.evaluate(() => { const b = [...window.e2ePanel.querySelectorAll('input[type=checkbox]')].at(-1); b.focus(); return b.checked; });
  await page.keyboard.press('Space');
  await page.waitForTimeout(100);
  check('Space sets "Show the header and footer"', by(await controls(), 'Layout').state === !box, { before: box });

  // axe-core on the panel and on nothing else: the page around it is YOOtheme's.
  if (!(await page.evaluate(() => !!window.axe))) await page.addScriptTag({ path: 'axe.min.js' });
  const found = await page.evaluate(async () => {
    const result = await window.axe.run(window.e2ePanel, { resultTypes: ['violations'] });
    const all = result.violations.flatMap(v => v.nodes.map(n => ({ rule: v.id, text: `${v.id} (${v.impact}): ${n.html.replace(/\s+/g, ' ').slice(0, 140)}` })));
    const colours = ['color-contrast', 'link-in-text-block'];
    return { rules: result.passes.length + result.violations.length, colours: all.filter(f => colours.includes(f.rule)).map(f => f.text), other: all.filter(f => !colours.includes(f.rule)).map(f => f.text) };
  });
  check('axe-core looked at the panel', found.rules > 5, found.rules);
  check('axe-core finds nothing in the panel but YOOtheme\'s colours', found.other.length === 0, found.other);
  if (found.colours.length) notes.push(`panel: axe-core on the colours of YOOtheme's customizer, the plugin sets none: ${[...new Set(found.colours.map(t => t.split(':')[0]))].join(', ')}, ${found.colours.length} elements, the first ${found.colours[0].slice(0, 160)}`);
  return done();
}
