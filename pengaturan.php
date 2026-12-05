<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: pages/LoginPage.html');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Aplikasi - FinMate</title>
    <link rel="stylesheet" href="assets/css/Style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jaldi:wght@400;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="app-layout">
        <!-- Overlay Mobile Sidebar -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <!-- Sidebar Kiri -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-brand">
                <img src="assets/img/Untitled_Design__6_-removebg-preview.png" alt="FinMate Logo" class="sidebar-logo">
                <span class="sidebar-title">FinMate</span>
            </div>

            <nav class="sidebar-nav">
                <a href="beranda.php" class="nav-item">
                    <svg width="26" height="22" viewBox="0 0 33 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12.375 24.75V13.5H20.625V24.75M4.125 10.125L16.5 2.25L28.875 10.125V22.5C28.875 23.0967 28.5853 23.669 28.0695 24.091C27.5538 24.5129 26.8543 24.75 26.125 24.75H6.875C6.14565 24.75 5.44618 24.5129 4.93046 24.091C4.41473 23.669 4.125 23.0967 4.125 22.5V10.125Z" stroke="#F3F3F3" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Beranda</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="26" height="26" viewBox="0 0 34 34" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9.91671 28.3333L2.83337 21.25L9.91671 14.1667L11.9 16.1854L8.25212 19.8333H18.4167V22.6667H8.25212L11.9 26.3146L9.91671 28.3333ZM24.0834 19.8333L22.1 17.8146L25.748 14.1667H15.5834V11.3333H25.748L22.1 7.68541L24.0834 5.66666L31.1667 12.75L24.0834 19.8333Z" fill="#F3F3F3"/>
                    </svg>
                    <span>Transaksi</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 25 25" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3.125 3.125H10.4167V10.4167H3.125V3.125ZM14.5833 3.125H21.875V10.4167H14.5833V3.125ZM14.5833 14.5833H21.875V21.875H14.5833V14.5833ZM3.125 14.5833H10.4167V21.875H3.125V14.5833Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Kategori</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M19 7H5C3.89543 7 3 7.89543 3 9V18C3 19.1046 3.89543 20 5 20H19C20.1046 20 21 19.1046 21 18V9C21 7.89543 20.1046 7 19 7Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M16 14C16.5523 14 17 13.5523 17 13C17 12.4477 16.5523 12 16 12C15.4477 12 15 12.4477 15 13C15 13.5523 15.4477 14 16 14Z" fill="#F3F3F3"/>
                        <path d="M3 10V6C3 4.89543 3.89543 4 5 4H18" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    <span>Budget</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="26" height="24" viewBox="0 0 30 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10.2625 15.6263L8.75 25.875L15 22.5L21.25 25.875L19.7375 15.615M23.75 9C23.75 13.3492 19.8325 16.875 15 16.875C10.1675 16.875 6.25 13.3492 6.25 9C6.25 4.65076 10.1675 1.125 15 1.125C19.8325 1.125 23.75 4.65076 23.75 9Z" stroke="#F3F3F3" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Tujuan Menabung</span>
                </a>

                <a href="#" class="nav-item">
                    <svg width="24" height="24" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M23.3333 9.33331L16.3333 2.33331H6.99996C6.38112 2.33331 5.78763 2.57915 5.35004 3.01673C4.91246 3.45432 4.66663 4.04781 4.66663 4.66665V23.3333C4.66663 23.9522 4.91246 24.5456 5.35004 24.9832C5.78763 25.4208 6.38112 25.6666 6.99996 25.6666H21C21.6188 25.6666 22.2123 25.4208 22.6499 24.9832C23.0875 24.5456 23.3333 23.9522 23.3333 23.3333V9.33331ZM16.3333 2.33331L16.3333 9.33331H23.3333M18.6666 15.1666H9.33329M18.6666 19.8333H9.33329M11.6666 10.5H9.33329" stroke="#F3F3F3" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Tagihan</span>
                </a>

                <a href="pengaturan.php" class="nav-item active">
                    <svg width="24" height="24" viewBox="0 0 27 27" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10.4062 24.75L9.95623 21.15C9.71248 21.0563 9.48279 20.9438 9.26716 20.8125C9.05154 20.6812 8.8406 20.5406 8.63435 20.3906L5.28748 21.7969L2.19373 16.4531L5.0906 14.2594C5.07185 14.1281 5.06248 14.0016 5.06248 13.8797V13.1203C5.06248 12.9984 5.07185 12.8719 5.0906 12.7406L2.19373 10.5469L5.28748 5.20312L8.63435 6.60938C8.8406 6.45937 9.05623 6.31875 9.28123 6.1875C9.50623 6.05625 9.73123 5.94375 9.95623 5.85L10.4062 2.25H16.5937L17.0437 5.85C17.2875 5.94375 17.5172 6.05625 17.7328 6.1875C17.9484 6.31875 18.1594 6.45937 18.3656 6.60938L21.7125 5.20312L24.8062 10.5469L21.9093 12.7406C21.9281 12.8719 21.9375 12.9984 21.9375 13.1203V13.8797C21.9375 14.0016 21.9187 14.1281 21.8812 14.2594L24.7781 16.4531L21.6844 21.7969L18.3656 20.3906C18.1594 20.5406 17.9437 20.6812 17.7187 20.8125C17.4937 20.9438 17.2687 21.0563 17.0437 21.15L16.5937 24.75H10.4062ZM13.5562 17.4375C14.6437 17.4375 15.5719 17.0531 16.3406 16.2844C17.1094 15.5156 17.4937 14.5875 17.4937 13.5C17.4937 12.4125 17.1094 11.4844 16.3406 10.7156C15.5719 9.94688 14.6437 9.5625 13.5562 9.5625C12.45 9.5625 11.5172 9.94688 10.7578 10.7156C9.99841 11.4844 9.61873 12.4125 9.61873 13.5C9.61873 14.5875 9.99841 15.5156 10.7578 16.2844C11.5172 17.0531 12.45 17.4375 13.5562 17.4375Z" fill="#F3F3F3"/>
                    </svg>
                    <span>Pengaturan</span>
                </a>

                <a href="#feedbackSection" class="nav-item">
                    <svg width="24" height="20" viewBox="0 0 28 23" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M24.5 14.375C24.5 14.8833 24.2542 15.3708 23.8166 15.7303C23.379 16.0897 22.7855 16.2917 22.1667 16.2917H8.16667L3.5 20.125V4.79167C3.5 4.28334 3.74583 3.79582 4.18342 3.43638C4.621 3.07693 5.21449 2.875 5.83333 2.875H22.1667C22.7855 2.875 23.379 3.07693 23.8166 3.43638C24.2542 3.79582 24.5 4.28334 24.5 4.79167V14.375Z" stroke="#F3F3F3" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Masukan</span>
                </a>
            </nav>

            <div class="sidebar-footer">
                <a href="auth/logout.php" class="logout-btn">Keluar</a>
            </div>
        </aside>

        <!-- Konten Utama -->
        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka Menu">☰</button>
                    <h1 class="greeting">Pengaturan Aplikasi</h1>
                </div>
            </header>

            <section class="settings-grid">
                <!-- Kolom Kiri -->
                <div class="settings-col">
                    <!-- Card Melaporkan Bug -->
                    <div class="settings-card">
                        <h2 class="settings-heading">Melaporkan</h2>
                        <p class="settings-desc">Laporkan masalah, bug, atau kendala saat menggunakan sistem</p>

                        <form id="reportForm">
                            <textarea class="settings-textarea" name="report_text" placeholder="Jelaskan kendala atau bug yang Anda alami.." required></textarea>
                            <button type="submit" class="settings-btn">Kirim Laporan</button>
                        </form>
                    </div>

                    <!-- Card Info Aplikasi -->
                    <div class="settings-card">
                        <h2 class="settings-heading-inter">Info Aplikasi</h2>
                        <div class="app-info-name">FinMate</div>
                        <p class="app-info-text">Versi 1.0.0</p>
                        <p class="app-info-text">Dikembangkan Oleh Tim FinMate</p>
                    </div>
                </div>

                <!-- Kolom Kanan -->
                <div class="settings-col">
                    <!-- Card Feedback -->
                    <div class="settings-card" id="feedbackSection">
                        <h2 class="settings-heading">Feedback</h2>

                        <div class="star-rating" id="starRating" aria-label="Beri penilaian bintang">
                            <button type="button" class="star-btn" data-value="1" aria-label="1 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                            <button type="button" class="star-btn" data-value="2" aria-label="2 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                            <button type="button" class="star-btn" data-value="3" aria-label="3 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                            <button type="button" class="star-btn" data-value="4" aria-label="4 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                            <button type="button" class="star-btn" data-value="5" aria-label="5 Bintang">
                                <svg width="34" height="32" viewBox="0 0 39 37" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M19.5 3.08334L24.5212 12.7342L35.75 14.2913L27.625 21.7992L29.5425 32.4058L19.5 27.3954L9.4575 32.4058L11.375 21.7992L3.25 14.2913L14.4788 12.7342L19.5 3.08334Z" stroke="#1E1E1E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        </div>

                        <form id="feedbackForm">
                            <input type="hidden" name="rating" id="ratingInput" value="0">
                            <textarea class="settings-textarea" name="feedback_text" placeholder="Tuliskan masukan Anda di sini.." required></textarea>
                            <button type="submit" class="settings-btn">Kirim Masukan</button>
                        </form>
                    </div>

                    <!-- Card Ubah Warna -->
                    <div class="settings-card">
                        <h2 class="settings-heading">Ubah Warna</h2>

                        <div class="theme-options">
                            <button type="button" class="theme-option theme-light-btn selected" id="lightThemeBtn">
                                <span class="theme-option-left">
                                    <svg width="32" height="30" viewBox="0 0 43 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M39.4168 19.5C39.4168 28.4746 31.3953 35.75 21.5002 35.75C11.6051 35.75 3.5835 28.4746 3.5835 19.5C3.5835 10.5254 11.6051 3.25 21.5002 3.25C31.3953 3.25 39.4168 10.5254 39.4168 19.5Z" stroke="#1E1E1E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Terang</span>
                                </span>
                                <svg width="46" height="32" viewBox="0 0 63 45" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M20.6667 2H42C52.3093 2 60.6667 11.0103 60.6667 22.125C60.6667 33.2397 52.3093 42.25 42 42.25H20.6667C10.3574 42.25 2 33.2397 2 22.125C2 11.0103 10.3574 2 20.6667 2ZM50 22.125C50 26.8885 46.4183 30.75 42 30.75C37.5817 30.75 34 26.8885 34 22.125C34 17.3615 37.5817 13.5 42 13.5C46.4183 13.5 50 17.3615 50 22.125Z" stroke="#1E1E1E" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>

                            <button type="button" class="theme-option theme-dark-btn" id="darkThemeBtn">
                                <span class="theme-option-left">
                                    <svg width="32" height="30" viewBox="0 0 43 39" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M39.4168 19.5C39.4168 28.4746 31.3953 35.75 21.5002 35.75C11.6051 35.75 3.5835 28.4746 3.5835 19.5C3.5835 10.5254 11.6051 3.25 21.5002 3.25C31.3953 3.25 39.4168 10.5254 39.4168 19.5Z" stroke="#ECFEFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Gelap</span>
                                </span>
                                <svg width="46" height="32" viewBox="0 0 63 43" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M20.6667 2H42C52.3093 2 60.6667 10.6185 60.6667 21.25C60.6667 31.8815 52.3093 40.5 42 40.5H20.6667C10.3574 40.5 2 31.8815 2 21.25C2 10.6185 10.3574 2 20.6667 2ZM28.6667 21.25C28.6667 25.8063 25.0849 29.5 20.6667 29.5C16.2484 29.5 12.6667 25.8063 12.6667 21.25C12.6667 16.6937 16.2484 13 20.6667 13C25.0849 13 28.6667 16.6937 28.6667 21.25Z" stroke="#F3F3F3" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script>
        // Toggle Sidebar Mobile
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const menuToggle = document.getElementById('menuToggle');

        function toggleSidebar() {
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }
        menuToggle.addEventListener('click', toggleSidebar);
        overlay.addEventListener('click', toggleSidebar);

        // Interaksi Rating Bintang
        const starBtns = document.querySelectorAll('.star-btn');
        const ratingInput = document.getElementById('ratingInput');

        starBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const val = Number(btn.dataset.value);
                ratingInput.value = val;
                starBtns.forEach(s => {
                    s.classList.toggle('active', Number(s.dataset.value) <= val);
                });
            });
        });

        // Pengalih Tema Terang / Gelap
        const lightThemeBtn = document.getElementById('lightThemeBtn');
        const darkThemeBtn = document.getElementById('darkThemeBtn');

        function applyTheme(theme) {
            const isDark = theme === 'dark';
            document.body.classList.toggle('dark-mode', isDark);
            lightThemeBtn.classList.toggle('selected', !isDark);
            darkThemeBtn.classList.toggle('selected', isDark);
            localStorage.setItem('finmate_theme', theme);
        }

        lightThemeBtn.addEventListener('click', () => applyTheme('light'));
        darkThemeBtn.addEventListener('click', () => applyTheme('dark'));
        applyTheme(localStorage.getItem('finmate_theme') || 'light');

        // Notifikasi sementara saat kirim laporan / feedback
        document.getElementById('reportForm').addEventListener('submit', e => {
            e.preventDefault();
            alert('Terima kasih! Laporan bug Anda telah dicatat.');
            e.target.reset();
        });

        document.getElementById('feedbackForm').addEventListener('submit', e => {
            e.preventDefault();
            alert('Terima kasih atas masukan dan penilaian Anda!');
            e.target.reset();
            ratingInput.value = 0;
            starBtns.forEach(s => s.classList.remove('active'));
        });
    </script>
</body>
</html>