import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import styles from './Layout.module.css';
import Header from './Header';
import Footer from './Footer';
import StaffRegisterModal from './StaffRegisterModal';
import { useTheme } from '../../Context/ThemeContext';

function hasRegisterErrors(errors) {
    return Boolean(
        errors?.invitation_code
        || errors?.agreed_to_privacy
        || errors?.['g-recaptcha-response']
    );
}

export default function Layout({ children, onLogoClick, mainVariant = 'default' }) {
  const { toggleTheme } = useTheme();
  const { errors, recaptchaSiteKey, url } = usePage().props;
  const [staffRegisterOpen, setStaffRegisterOpen] = useState(false);

  const mainClass = [
    styles.main,
    mainVariant === 'fullBleed' ? styles.mainFullBleed : '',
  ].filter(Boolean).join(' ');

  useEffect(() => {
    const params = new URLSearchParams(window.location.search);

    if (params.get('staff_register') === '1') {
      setStaffRegisterOpen(true);
      params.delete('staff_register');
      const next = `${window.location.pathname}${params.toString() ? `?${params}` : ''}`;
      window.history.replaceState({}, '', next);
    }
  }, [url]);

  useEffect(() => {
    if (hasRegisterErrors(errors)) {
      setStaffRegisterOpen(true);
    }
  }, [errors]);

  return (
    <div className={styles.layout}>
      <Header onLogoClick={onLogoClick} onThemeToggle={toggleTheme} />
      <main className={mainClass}>
        {children}
      </main>
      <Footer onOpenStaffRegister={() => setStaffRegisterOpen(true)} />
      <StaffRegisterModal
        open={staffRegisterOpen}
        onClose={() => setStaffRegisterOpen(false)}
        recaptchaSiteKey={recaptchaSiteKey}
      />
    </div>
  );
}
