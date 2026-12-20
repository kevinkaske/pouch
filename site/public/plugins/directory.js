const search = document.querySelector('search');
const input = search.querySelector('input');
const statusText = search.querySelector('[role="status"]');
const plugins = document.querySelectorAll('.plugin-list article');

function filterPlugins() {
    const query = input.value.trim().toLowerCase();
    let count = 0;
    for (const plugin of plugins) {
        const text = [plugin.dataset.category, plugin.textContent].join(' ').toLowerCase();
        plugin.hidden = !text.includes(query);
        if (!plugin.hidden) count++;
    }
    statusText.textContent = count ? count + (count === 1 ? ' plugin' : ' plugins') : 'No plugins found. Try “shipping” or “payments”.';
}

input.addEventListener('input', filterPlugins);
search.hidden = false;
filterPlugins();
document.getElementById('year').textContent = new Date().getFullYear();
