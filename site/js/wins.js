/* VanaThar Digital: the clients the owner chose to show. The section stays hidden while there are none. */
fetch('api/wins.php').then((r) => r.json()).then(({ wins }) => {
  if (!wins.length) return;
  const box = document.querySelector('[data-wins]');
  box.querySelector('ul').append(...wins.map((w) => {
    const li = document.createElement('li');
    const add = (tag, text, className = '') => text && li.append(Object.assign(document.createElement(tag), { textContent: text, className }));
    add('h3', w.name);
    add('p', w.about, 'people__role');
    add('p', w.body);
    return li;
  }));
  box.hidden = false;
}).catch(() => {});
