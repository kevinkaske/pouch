// Keep bookmarks to the former homepage section working.
function redirectPluginBookmark() {
    if (['#plugins', '#shipstation', '#square'].includes(location.hash)) {
        location.replace('plugins/' + (location.hash === '#plugins' ? '' : location.hash));
    }
}
redirectPluginBookmark();
window.addEventListener('hashchange', redirectPluginBookmark);

const choices = document.querySelectorAll('.choices a');
const screenshot = document.querySelector('figure img');

for (const choice of choices) {
    choice.addEventListener('click', event => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        for (const link of choices) link.removeAttribute('aria-current');
        choice.setAttribute('aria-current', 'true');
        screenshot.alt = choice.querySelector('strong').textContent + ' with sample data';
        screenshot.src = choice.href;
        for (const link of document.querySelectorAll('figure a')) link.href = choice.href;
    });
}

document.getElementById('year').textContent = new Date().getFullYear();
