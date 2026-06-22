import React, { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';
import ReCAPTCHA from 'react-google-recaptcha';
import styles from '../../Pages/Auth/Register.module.css';

export default function StaffRegisterModal({ open, onClose, recaptchaSiteKey }) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        invitation_code: '',
        agreed_to_privacy: false,
        'g-recaptcha-response': null,
    });

    const [showPrivacy, setShowPrivacy] = useState(false);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                onClose();
            }
        };

        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', onKeyDown);

        return () => {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [open, onClose]);

    if (!open) {
        return null;
    }

    const handleClose = () => {
        clearErrors();
        reset();
        setShowPrivacy(false);
        onClose();
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/register', {
            preserveScroll: true,
            onSuccess: () => handleClose(),
        });
    };

    return (
        <>
            <div
                className={styles.registerModalOverlay}
                onClick={handleClose}
                role="presentation"
            >
                <div
                    className={styles.registerModalPanel}
                    onClick={(e) => e.stopPropagation()}
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="staff-register-title"
                >
                    <button
                        type="button"
                        className={styles.registerModalClose}
                        onClick={handleClose}
                        aria-label="Закрыть"
                    >
                        ✕
                    </button>

                    <div className={styles.registerCard}>
                        <div className={styles.cardIcon}>
                            <img src="/images/doctor3.png" className={styles.icon} />                       </div>

                        <h2 id="staff-register-title" className={styles.cardTitle}>
                            Вход медработника
                        </h2>
                        <p className={styles.cardSubtitle}>
                            Введите пригласительный код, полученный от администратора
                        </p>

                        <form onSubmit={handleSubmit} className={styles.form}>
                            <div className={styles.formGroup}>
                                <label className={styles.formLabel}>
                                    Пригласительный код <span className={styles.required}>*</span>
                                </label>
                                <div className={styles.inputWrapper}>
                                    <img src="/images/key.png" className={styles.inputIcon} />
                                    <input
                                        type="text"
                                        value={data.invitation_code}
                                        onChange={(e) => setData('invitation_code', e.target.value)}
                                        className={`${styles.formInput} ${errors.invitation_code ? styles.inputError : ''}`}
                                        // placeholder=""
                                        required
                                        autoFocus
                                    />
                                </div>
                                {errors.invitation_code && (
                                    <p className={styles.errorMessage}>{errors.invitation_code}</p>
                                )}
                            </div>

                            <div className={styles.formGroup}>
                                <label className={styles.checkboxLabel}>
                                    <input
                                        type="checkbox"
                                        checked={data.agreed_to_privacy}
                                        onChange={(e) => setData('agreed_to_privacy', e.target.checked)}
                                        className={styles.checkboxInput}
                                        required
                                    />
                                    <span className={styles.checkboxText}>
                                        Я соглашаюсь с{' '}
                                        <button
                                            type="button"
                                            onClick={() => setShowPrivacy(true)}
                                            className={styles.privacyLink}
                                        >
                                            политикой конфиденциальности
                                        </button>
                                    </span>
                                </label>
                                {errors.agreed_to_privacy && (
                                    <p className={styles.errorMessage}>{errors.agreed_to_privacy}</p>
                                )}
                            </div>

                            {recaptchaSiteKey ? (
                                <div className={styles.captchaWrapper}>
                                    <ReCAPTCHA
                                        sitekey={recaptchaSiteKey}
                                        onChange={(token) => setData('g-recaptcha-response', token)}
                                    />
                                    {errors['g-recaptcha-response'] && (
                                        <p className={styles.errorMessage}>{errors['g-recaptcha-response']}</p>
                                    )}
                                </div>
                            ) : null}

                            <button
                                type="submit"
                                disabled={processing}
                                className={styles.submitButton}
                            >
                                {processing ? (
                                    <>
                                        <span className={styles.spinner} />
                                        Регистрация...
                                    </>
                                ) : (
                                    'Зарегистрироваться'
                                )}
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            {showPrivacy && (
                <div className={styles.modalOverlay} onClick={() => setShowPrivacy(false)}>
                    <div className={styles.modalContent} onClick={(e) => e.stopPropagation()}>
                        <div className={styles.modalHeader}>
                            <span className={styles.modalIcon}>🔒</span>
                            <h3 className={styles.modalTitle}>Политика конфиденциальности</h3>
                            <button
                                type="button"
                                className={styles.modalClose}
                                onClick={() => setShowPrivacy(false)}
                            >
                                ✕
                            </button>
                        </div>
                        <div className={styles.modalBody}>
                            <p>
                                Мы собираем только ваши данные для идентификации.
                                Данные не передаются третьим лицам.
                            </p>
                            <ul className={styles.modalList}>
                                <li>✅ Ваши данные защищены</li>
                                <li>✅ Доступ только у авторизованных сотрудников</li>
                                <li>✅ Данные используются только для регистрации</li>
                            </ul>
                        </div>
                        <button
                            type="button"
                            onClick={() => setShowPrivacy(false)}
                            className={styles.modalButton}
                        >
                            Понятно
                        </button>
                    </div>
                </div>
            )}
        </>
    );
}
