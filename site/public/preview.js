// Keep bookmarks to the former homepage sections working.
function redirectSectionBookmark() {
    if (location.hash === '#store-guide') {
        location.replace('merchant-guide/');
    } else if (location.hash === '#technical') {
        location.replace('technical-guide/');
    } else if (location.hash === '#faq') {
        location.replace('faq/');
    } else if (['#plugins', '#shipstation', '#square'].includes(location.hash)) {
        location.replace('plugins/' + (location.hash === '#plugins' ? '' : location.hash));
    }
}
redirectSectionBookmark();
window.addEventListener('hashchange', redirectSectionBookmark);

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
