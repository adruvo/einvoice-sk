let theme = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
try {
    theme = localStorage.getItem('theme') ?? theme;
} catch { /* Storage is blocked, the system setting is used. */ }
document.documentElement.dataset.theme = theme;
