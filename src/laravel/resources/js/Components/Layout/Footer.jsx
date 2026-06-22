import styles from './Footer.module.css';
import { Link, router, usePage } from '@inertiajs/react';

export default function Footer({ onOpenStaffRegister }) {
    const currentYear = new Date().getFullYear();
    const { auth } = usePage().props;
    const user = auth?.user;
    const isStaff = user?.is_medical_staff || user?.is_admin;

    const handleLogout = (e) => {
        e.preventDefault();
        router.post('/logout');
    };

    const handleOpenRegister = (e) => {
        e.preventDefault();
        onOpenStaffRegister?.();
    };

    return (
        <footer className={styles.footer}>
            <div className={styles.container}>
                <div className={styles.grid}>

                    <div className={styles.column}>
                        <h4 className={styles.columnTitle}>Информация</h4>
                        <ul className={styles.linksList}>
                            <li><Link href="/#about" className={styles.link}>О проекте</Link></li>
                            <li><Link href="/privacy" className={styles.link}>Политика<br /> конфиденциальности</Link></li>
                        </ul>
                    </div>
                    <div className={styles.column}>
                        <div className={styles.logoSection}>
                            <img
                                src="/images/russia-icon.png"
                                alt="Россия"
                                className={styles.icon}
                            />
                            <h3 className={styles.logoText}>Клещам.net</h3>
                        </div>
                        <Link href="/protection#precautions" className={styles.helpmeLink}>
                            Актуальная информация о мерах предосторожности
                        </Link>
                        {isStaff ? (
                            <button
                                type="button"
                                onClick={handleLogout}
                                className={styles.authAction}
                            >
                                Выйти ({user.name})
                            </button>
                        ) : (
                            <button
                                type="button"
                                onClick={handleOpenRegister}
                                className={styles.authAction}
                            >
                                Из мед. организации? Войти
                            </button>
                        )}

                    </div>
                    <div className={styles.column}>
                        <h4 className={styles.columnTitleContacts}>Контакты</h4>
                        <ul className={styles.contactsList}>
                            <li>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z" />
                                </svg>
                                <span>Москва, Россия</span>
                            </li>
                            <li>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z" />
                                </svg>
                                <a href="mailto:info@klesham.net">info@klesham.net</a>
                            </li>
                        </ul>
                    </div>
                </div>

                <div className={styles.bottom}>
                    <p>© {currentYear} Клещам.net. Все права защищены.</p>
                </div>
            </div>
        </footer>
    );
}
