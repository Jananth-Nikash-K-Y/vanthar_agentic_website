/* VanaThar Digital: growth planner.
   A few plain rules that run in the visitor's browser. Nothing is sent anywhere.
   Change the rules below; service names and summaries are read from the services section on the page. */
(() => {
  const form = document.querySelector('[data-planner]');
  if (!form) return;
  const box = document.querySelector('[data-planner-output]');
  const status = box.querySelector('[data-status]');
  const log = box.querySelector('[data-log]');
  const plan = box.querySelector('[data-plan]');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');

  const FIRST = { start: ['strategy', 'websites'], quiet: ['analytics'], growing: [] }; // what each stage needs first
  const GOAL = { // what serves each goal, in order (ids match services.html#id and the contact form)
    found: ['seo', 'content', 'analytics'],
    leads: ['websites', 'ads', 'analytics'],
    brand: ['content', 'social', 'ads'],
    clarity: ['analytics', 'strategy', 'websites'],
  };
  const SAY = {
    start: 'Nothing to build on yet, so a plan and a website come first.',
    quiet: 'Something is already live, so measure it before changing it.',
    growing: 'The foundations are working, so go straight to your goal.',
    found: 'Search and useful content help people find you.',
    leads: 'A site that turns visits into enquiries, then paid reach.',
    brand: 'Steady content and social build recognition.',
    clarity: 'Measure first, then decide what to change.',
  };

  const wait = (ms) => new Promise((done) => setTimeout(done, reduced.matches ? 0 : ms));
  const el = (tag, text, className = '') => Object.assign(document.createElement(tag), { textContent: text, className });
  let run = 0;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const me = ++run;
    const stage = form.querySelector('[name="stage"]:checked');
    const goal = form.querySelector('[name="goal"]:checked');
    const ids = [...new Set([...FIRST[stage.value], ...GOAL[goal.value]])].slice(0, 3);
    const thoughts = [
      ['Reading your answers', `${stage.labels[0].textContent.trim()} · ${goal.labels[0].textContent.trim()}`],
      ["Checking what's already in place", SAY[stage.value]],
      ['Matching services to your goal', SAY[goal.value]],
      ['Putting the steps in order', 'One at a time, so each step builds on the last.'],
    ];

    box.dataset.state = 'thinking';
    status.textContent = 'Thinking it through';
    log.replaceChildren();
    plan.replaceChildren();
    box.scrollIntoView({ block: 'nearest' });
    for (const [doing, found] of thoughts) {
      const line = el('li', doing);
      log.append(line);
      await wait(600);
      if (me !== run) return; // a newer answer took over
      line.dataset.done = '';
      line.append(el('span', found));
    }

    const steps = el('ol', '', 'planner__steps');
    for (const id of ids) {
      const li = document.createElement('li');
      li.append(document.querySelector(`#services .service-link[href$="#${id}"]`).cloneNode(true));
      steps.append(li);
    }
    const cta = el('a', 'Talk to us about step 1', 'btn btn--primary');
    cta.href = `contact.html?service=${ids[0]}`;
    plan.replaceChildren(steps, cta, el('p', "A starting point, not a promise. We'll shape the real plan with you.", 'planner__note'));
    box.dataset.state = 'done';
    status.textContent = `Suggested plan: ${ids.length} steps`;
  });
})();
