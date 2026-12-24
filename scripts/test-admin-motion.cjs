const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '..', 'admin', 'admin-motion.js'), 'utf8');

function run(values, { reduced = false, observer = false } = {}) {
    const elements = values.map(textContent => ({ textContent }));
    const frames = [];
    let notify;
    class Observer {
        constructor(callback) { notify = callback; }
        observe() {}
        unobserve() {}
    }
    const window = { matchMedia: () => ({ matches: reduced }) };
    if (observer) window.IntersectionObserver = Observer;
    vm.runInNewContext(source, {
        window, document: { querySelectorAll: () => elements }, Intl,
        IntersectionObserver: Observer, requestAnimationFrame: callback => frames.push(callback)
    });
    if (notify) notify(elements.map(target => ({ target, isIntersecting: true })));
    const tick = time => { for (const callback of frames.splice(0)) callback(time); };
    return { elements, tick, frames };
}

for (const observer of [false, true]) {
    const original = ['1,234.56 €', '12', '0.25 €', '-42.50 €', '0.00 €', '—', 'Produkti 12'];
    const { elements, tick, frames } = run(original, { observer });
    assert.equal(elements[0].textContent, '0.00 €');
    tick(0); tick(425);
    assert.match(elements[0].textContent, /^1,\d{3}\.\d{2} €$/);
    tick(850);
    assert.deepEqual(elements.map(el => el.textContent), original);
    assert.equal(frames.length, 0);
}
const reduced = run(['1,234.56 €'], { reduced: true });
assert.equal(reduced.elements[0].textContent, '1,234.56 €');
assert.equal(reduced.frames.length, 0);
console.log('Admin motion tests passed.');
