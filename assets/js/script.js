document.addEventListener('DOMContentLoaded', function() {
    // Toggle sidebar
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const menuToggle = document.getElementById('menuToggle');

    function toggleSidebar() {
        if (sidebar && overlay) {
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }
    }

    if (menuToggle) {
        menuToggle.addEventListener('click', toggleSidebar);
    }

    if (overlay) {
        overlay.addEventListener('click', toggleSidebar);
    }

    // Interaksi Rating Bintang
    const starBtns = document.querySelectorAll('.star-btn');
    const ratingInput = document.getElementById('ratingInput');

    if (starBtns.length > 0 && ratingInput) {
        starBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const val = Number(btn.dataset.value);
                ratingInput.value = val;
                starBtns.forEach(s => {
                    s.classList.toggle('active', Number(s.dataset.value) <= val);
                });
            });
        });
    }

    // Pengalih Tema Terang / Gelap (Dark/Light Mode) lintas seluruh halaman
    const lightThemeBtn = document.getElementById('lightThemeBtn');
    const darkThemeBtn = document.getElementById('darkThemeBtn');

    function applyTheme(theme) {
        const isDark = theme === 'dark';
        document.body.classList.toggle('dark-mode', isDark);

        if (lightThemeBtn && darkThemeBtn) {
            lightThemeBtn.classList.toggle('selected', !isDark);
            darkThemeBtn.classList.toggle('selected', isDark);
        }
        localStorage.setItem('finmate_theme', isDark ? 'dark' : 'light');
    }

    // Terapkan tema tersimpan di semua halaman
    applyTheme(localStorage.getItem('finmate_theme') || 'light');

    if (lightThemeBtn && darkThemeBtn) {
        lightThemeBtn.addEventListener('click', () => applyTheme('light'));
        darkThemeBtn.addEventListener('click', () => applyTheme('dark'));
    }
});
