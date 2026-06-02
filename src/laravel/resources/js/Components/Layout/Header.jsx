import styles from './Header.module.css';
import { Link } from '@inertiajs/react';

export default function Header({ onLogoClick }) {
  const handleLogoClick = (e) => {
    e.preventDefault();
    if (onLogoClick) {
      onLogoClick();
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
            <h1 className={styles.title}>Клещам.net</h1>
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
          <Link href="/faq" className={styles.navLink}>
            FAQ
          </Link>
        </nav>
      </div>
    </header>
  );
}