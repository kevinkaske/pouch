const toggle = document.querySelector('.cedar-menu-toggle');
const navigation = document.querySelector('#cedar-primary-nav');

toggle.hidden = false;
navigation.dataset.collapsible = '';

function setMenuOpen(open) {
    toggle.setAttribute('aria-expanded', String(open));
    navigation.toggleAttribute('data-open', open);
}

toggle.addEventListener('click', () => {
    setMenuOpen(toggle.getAttribute('aria-expanded') === 'false');
});

document.querySelector('.cedar-header').addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true' && toggle.offsetWidth) {
        setMenuOpen(false);
        toggle.focus();
    }
});

document.getElementById('year').textContent = new Date().getFullYear();

const guideMenu = document.querySelector('.guide-menu');
if (guideMenu) {
    guideMenu.addEventListener('keydown', event => {
        if (event.key === 'Escape' && guideMenu.open) {
            guideMenu.open = false;
            guideMenu.querySelector('summary').focus();
        }
    });
    function closeOutsideGuides(event) {
        if (!guideMenu.contains(event.target)) guideMenu.open = false;
    }
    document.addEventListener('click', closeOutsideGuides);
    document.addEventListener('focusin', closeOutsideGuides);
}
