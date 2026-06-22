import styles from './Header.module.css';
import { Link, router } from '@inertiajs/react';
import { useTheme } from '../../Context/ThemeContext';

export default function Header({ onLogoClick, onThemeToggle }) {
  const { theme } = useTheme();

  const handleLogoClick = (e) => {
    e.preventDefault();
    if (onLogoClick) {
      onLogoClick();
    } else {
      router.visit('/');
    }
  };

  return (
    <header className={styles.header}>
      <div className={styles.container}>
        <div className={styles.logoSection}>
          <div onClick={handleLogoClick} className={styles.logoLink} style={{ cursor: 'pointer' }}>
            <img
              src="/images/russia-icon.png"
              alt="Россия"
              className={styles.icon}
            />
          </div>
          <div>
            <Link href="/" className={styles.titleLink}>
              <h1 className={styles.title}>Клещам.net</h1>
            </Link>
          </div>
        </div>
        <nav className={styles.nav}>
          <Link href="/" className={styles.navLink}>
            Главная
          </Link>
          <Link href="/incidents" className={styles.navLink}>
            Карта угроз
          </Link>
          <Link href="/statistics" className={styles.navLink}>
            Статистика
          </Link>
          <Link href="/protection" className={`${styles.navLink} ${styles.navLinkFaq}`}>
            Угроза<br />и защита
          </Link>

          <button
            onClick={onThemeToggle}
            className={styles.themeToggle}
            aria-label="Переключить тему"
            type="button"
          >
            {theme === 'light' ? (
              <img src="/images/2icon-night.png" alt="Темная тема" width="20" height="20" />
            ) : (
              <img src="/images/1icon-night.png" alt="Светлая тема" width="20" height="20" />
            )}
          </button>
        </nav>
      </div>
    </header>
  );
}
