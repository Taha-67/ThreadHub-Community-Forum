(() => {
  const page = document.documentElement;
  let theme = page.dataset.savedTheme;
  if (!theme) {
    try {
      theme = JSON.parse(localStorage.getItem('threadhub:forum:preferences'))?.theme;
    } catch {}
  }
  if (theme === 'system') theme = matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
  if (['oled', 'dark', 'light'].includes(theme)) page.dataset.theme = theme;
})();
