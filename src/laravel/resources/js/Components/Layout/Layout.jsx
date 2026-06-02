// Layout.jsx
import styles from './Layout.module.css';
import Header from './Header';
import Footer from './Footer';

export default function Layout({ children, onLogoClick }) {
  return (
    <div className={styles.layout}>
      <Header onLogoClick={onLogoClick} />
      <main className={styles.main}>
        {children}
      </main>
      <Footer />
    </div>
  );
}