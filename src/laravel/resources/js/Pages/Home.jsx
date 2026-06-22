import React, { useState } from 'react';
import { Head } from '@inertiajs/react';
import styles from './Home.module.css';

const RISK_LEVEL_LABELS = {
    CRITICAL: 'Критический',
    HIGH: 'Высокий',
    MODERATE: 'Умеренный',
    LOW: 'Низкий',
};

export default function Home({ alerts = [], districts = [], aboutText, summary = {} }) {
    const [riskData, setRiskData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [selectedDistrictId, setSelectedDistrictId] = useState('');
    const [dataSourcesOpen, setDataSourcesOpen] = useState(false);

    const fetchPointRisk = async (lat, lon) => {
        setLoading(true);
        setError(null);

        try {
            const response = await fetch(`/api/v1/map/point-risk?lat=${lat}&lon=${lon}`);
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || data.error || 'Ошибка API');
            }

            setRiskData(data);
        } catch (err) {
            setError(err.message || 'Не удалось получить данные о риске');
            setRiskData(null);
        } finally {
            setLoading(false);
        }
    };

    const getLocation = () => {
        if (!navigator.geolocation) {
            setError('Геолокация не поддерживается вашим браузером');
            return;
        }

        setSelectedDistrictId('');

        navigator.geolocation.getCurrentPosition(
            (position) => {
                const { latitude, longitude } = position.coords;
                fetchPointRisk(latitude, longitude);
            },
            () => {
                setError('Доступ к геолокации запрещён. Пожалуйста, разрешите доступ.');
                setLoading(false);
            },
            { enableHighAccuracy: true, timeout: 15000 }
        );
    };

    const handleDistrictSelect = (event) => {
        const districtId = event.target.value;
        setSelectedDistrictId(districtId);

        if (!districtId) {
            return;
        }

        const district = districts.find((d) => String(d.id) === districtId);

        if (district) {
            fetchPointRisk(district.lat, district.lon);
        }
    };

    const getDiseaseRisk = (type) => {
        if (!riskData) return '—';

        const isEndemic = riskData.location?.is_endemic;
        if (type === 'borreliosis') {
            return isEndemic ? '40%' : '5%';
        }
        return isEndemic ? '15%' : '2%';
    };

    return (
        <>
            <Head title="Главная" />

            <div className={styles.pageContainer}>
                <section className={styles.mapSection}>
                    <div className={styles.mapHeader}>
                        <div className={`${styles.sectionHeading} ${styles.sectionHeadingInline}`}>
                            <img src="/images/marker.png" className={styles.sectionTitleIcon} alt="" />
                            <h2 className={styles.sectionTitle}>Ваш район</h2>
                        </div>
                        <div className={styles.mapActions}>
                            <select
                                className={styles.districtSelect}
                                value={selectedDistrictId}
                                onChange={handleDistrictSelect}
                                disabled={loading || districts.length === 0}
                            >
                                <option value="">Выберите район из списка</option>
                                {districts.map((district) => (
                                    <option key={district.id} value={district.id}>
                                        {district.name}
                                    </option>
                                ))}
                            </select>
                            <button
                                onClick={getLocation}
                                disabled={loading}
                                className={`${styles.locationButton} btn-theme-fixed`}
                            >
                                {loading ? 'Определение...' : 'Определить мой район'}
                            </button>
                        </div>
                    </div>

                    <div className={styles.mapCard}>
                        {error ? (
                            <div className={styles.errorBox}>
                                <span>⚠️</span>
                                <p>{error}</p>
                                <button onClick={getLocation} className={styles.retryButton}>
                                    Попробовать снова
                                </button>
                            </div>
                        ) : riskData ? (
                            <div className={styles.riskInfo}>
                                <div className={styles.riskLocation}>
                                    <img src="/images/marker.png" className={styles.locationIcon} alt="" />
                                    <div>
                                        <h3 className={styles.districtName}>
                                            {riskData.location?.district || 'Район не определён'}
                                        </h3>
                                        {riskData.location?.admin_okrug && (
                                            <p className={styles.locationType}>
                                                {riskData.location.admin_okrug}
                                            </p>
                                        )}
                                        <p className={styles.locationType}>
                                            {riskData.location?.type === 'nature' ? '🌳 Природная зона' : '🏙️ Городская зона'}
                                            {riskData.location?.name && riskData.location.name !== riskData.location?.district && (
                                                <> · {riskData.location.name}</>
                                            )}
                                        </p>
                                        {riskData.location?.address && (
                                            <p className={styles.locationType}>
                                                {riskData.location.address}
                                            </p>
                                        )}
                                        {riskData.location?.lat != null && (
                                            <p className={styles.locationType}>
                                                {Number(riskData.location.lat).toFixed(5)}, {Number(riskData.location.lon).toFixed(5)}
                                                {!riskData.location.within_moscow && ' · координаты вне карты Москвы'}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div className={styles.riskGrid}>
                                    <div className={styles.riskItem}>
                                        <span className={styles.riskLabel}>Риск укуса</span>
                                        <div className={styles.riskValue}>
                                            <span className={styles.riskNumber}>
                                                {(riskData.risk.risk * 100).toFixed(1)}%
                                            </span>
                                            <span className={`${styles.riskBadge} ${
                                                riskData.risk.level === 'CRITICAL' ? styles.badgeCritical :
                                                riskData.risk.level === 'HIGH' ? styles.badgeHigh :
                                                riskData.risk.level === 'MODERATE' ? styles.badgeModerate :
                                                styles.badgeLow
                                            }`}>
                                                {RISK_LEVEL_LABELS[riskData.risk.level] || riskData.risk.level}
                                            </span>
                                        </div>
                                    </div>

                                    <div className={styles.riskItem}>
                                        <span className={styles.riskLabel}>Эндемичность</span>
                                        <div className={styles.riskValue}>
                                            <span className={styles.endemicStatus}>
                                                {riskData.location?.is_endemic ? '⚠️ Да' : '✅ Нет'}
                                            </span>
                                        </div>
                                    </div>

                                    <div className={styles.riskItem}>
                                        <span className={styles.riskLabel}>Боррелиоз</span>
                                        <div className={styles.riskValue}>
                                            <span className={styles.diseaseRisk}>{getDiseaseRisk('borreliosis')}</span>
                                        </div>
                                    </div>

                                    <div className={styles.riskItem}>
                                        <span className={styles.riskLabel}>Энцефалит</span>
                                        <div className={styles.riskValue}>
                                            <span className={styles.diseaseRisk}>{getDiseaseRisk('encephalitis')}</span>
                                        </div>
                                    </div>
                                </div>

                                {riskData.monitoring_data?.index_activity != null && (
                                    <div className={styles.weatherRow}>
                                        🕷️ Индекс активности: {(riskData.monitoring_data.index_activity * 100).toFixed(0)}%
                                    </div>
                                )}

                                {riskData.risk?.weights_used && (
                                    <div className={styles.weatherRow}>
                                        📊 Модель: T×{((riskData.risk.weights_used.w_temp ?? 0) * 100).toFixed(0)}%
                                        {' '}+ H×{((riskData.risk.weights_used.w_hum ?? 0) * 100).toFixed(0)}%
                                        {riskData.risk.weights_used.sample_size > 0 && (
                                            <span> ({riskData.risk.weights_used.sample_size} наблюдений)</span>
                                        )}
                                    </div>
                                )}

                                {riskData.weather && (
                                    <div className={styles.weatherRow}>
                                        🌡️ {riskData.weather.temperature}°C &nbsp;|&nbsp; 💧 {riskData.weather.humidity}%
                                        {riskData.weather.source_label && (
                                            <span> · {riskData.weather.source_label}</span>
                                        )}
                                    </div>
                                )}

                                <div className={styles.recommendationBox}>
                                    <span className={styles.recommendationIcon}>💡</span>
                                    <p className={styles.recommendationText}>
                                        {riskData.recommendations}
                                    </p>
                                </div>
                            </div>
                        ) : (
                            <div className={styles.placeholderBox}>
                                 <img src="/images/area.png" className={styles.placeholderIcon} /> 
                                <p className={styles.placeholderText}>
                                    Выберите район из списка или нажмите «Определить мой район»
                                </p>
                            </div>
                        )}
                    </div>
                </section>

                <section className={styles.alertsSection}>
                    <div className={styles.sectionHeading}>
                        <img src="/images/alert.png" className={styles.sectionTitleIcon2} alt="" />
                        <h2 className={styles.sectionTitle}>Оповещения</h2>
                    </div>
                    <div className={styles.alertsContainer}>
                        {alerts.length > 0 ? (
                            alerts.map((alert, index) => (
                                <div
                                    key={index}
                                    className={`${styles.alertCard} ${
                                        alert.type === 'critical' ? styles.alertCritical :
                                        alert.type === 'high' ? styles.alertHigh :
                                        styles.alertInfo
                                    }`}
                                >
                                    <div className={styles.alertIcon}>
                                        {alert.type === 'critical' ? '🚨' :
                                         alert.type === 'high' ? '⚠️' : 'ℹ️'}
                                    </div>
                                    <div className={styles.alertContent}>
                                        <h4 className={styles.alertTitle}>{alert.title}</h4>
                                        <p className={styles.alertMessage}>{alert.message}</p>
                                        <span className={styles.alertTime}>{alert.time}</span>
                                    </div>
                                </div>
                            ))
                        ) : (
                            <div className={styles.noAlerts}>
                                <img src="/images/check-box.png" alt="" className={styles.noAlertsIcon} />
                                <p>Нет активных оповещений</p>
                            </div>
                        )}
                    </div>
                </section>

                <section id="about" className={styles.aboutSection}>
                    <div className={styles.sectionHeading}>
                        <h2 className={styles.sectionTitle}>О проекте</h2>
                    </div>
                    <div className={styles.aboutCard}>
                        <div className={styles.aboutContent}>
                            <h3 className={styles.aboutTitle}>
                                {aboutText?.title || 'Клещам.net — мониторинг клещевых инфекций'}
                            </h3>
                            <div className={styles.aboutText}>
                                <p>{aboutText?.description}</p>
                                <div className={styles.aboutGrid}>
                                    <div className={styles.aboutItem}>
                                        <span>🎯</span>
                                        <div>
                                            <h4>Цель</h4>
                                            <p>Снизить риск заражения через информирование</p>
                                        </div>
                                    </div>
                                    <div className={styles.aboutItem}>
                                        <span>📊</span>
                                        <div>
                                            <h4>Данные</h4>
                                            <p>Метеоданные + эпидемиологическая статистика</p>
                                        </div>
                                    </div>
                                    <div className={styles.aboutItem}>
                                        <span>🧮</span>
                                        <div>
                                            <h4>Модель</h4>
                                            <p>Корреляция Пирсона + факторный анализ</p>
                                        </div>
                                    </div>
                                    <div className={styles.aboutItem}>
                                        <span>🔄</span>
                                        <div>
                                            <h4>Обновление</h4>
                                            <p>Ежедневный пересчёт рисков</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section className={styles.dataSourcesSection}>
                    <div className={styles.dataSourcesAccordion}>
                        <button
                            type="button"
                            className={`${styles.dataSourcesAccordionHeader} btn-theme-fixed`}
                            onClick={() => setDataSourcesOpen((open) => !open)}
                            aria-expanded={dataSourcesOpen}
                        >
                            <span className={styles.dataSourcesAccordionHeading}>
                                <img src="/images/info.png" className={styles.sectionTitleIcon} alt="" />
                                <span className={styles.dataSourcesAccordionTitle}>Откуда берутся данные</span>
                            </span>
                            <span
                                className={`${styles.dataSourcesAccordionIcon} ${dataSourcesOpen ? styles.dataSourcesAccordionIconOpen : ''}`}
                                aria-hidden="true"
                            >
                                {dataSourcesOpen ? '−' : '+'}
                            </span>
                        </button>
                        <div
                            className={`${styles.dataSourcesAccordionContent} ${dataSourcesOpen ? styles.dataSourcesAccordionContentOpen : ''}`}
                        >
                            <div className={styles.dataSourcesCard}>
                                <div className={styles.dataSourceItem}>
                                    <h4>🌤️ Погода (сейчас)</h4>
                                    <p>
                                        Open-Meteo — основной источник; при недоступности используется резерв Met.no.
                                        Ответы кэшируются в Redis на 1 час.
                                    </p>
                                </div>
                                <div className={styles.dataSourceItem}>
                                    <h4 className={styles.dataSourceHeading}>
                                        <img src="/images/calendar.png" className={styles.dataSourceIcon} alt="" />
                                        Архив
                                    </h4>
                                    <p>
                                        Open-Meteo Historical API через сетку опорных точек (7 или 21)
                                        с интерполяцией IDW к каждому району — ~7–21 запрос вместо 146.
                                    </p>
                                </div>
                                <div className={styles.dataSourceItem}>
                                    <h4>Прогноз «завтра»</h4>
                                    <p>
                                        Сетка из 7 опорных точек по Москве (центр, стороны света, Зеленоград, ТиНАО).
                                        Погода интерполируется (IDW) к каждому району — ~7 запросов вместо 146.
                                    </p>
                                </div>
                                <div className={styles.dataSourceItem}>
                                    <h4>🗺️ Границы районов</h4>
                                    <p>
                                        Открытые GeoJSON-данные административных границ Москвы и Nominatim для адреса.
                                    </p>
                                </div>
                                <div className={styles.dataSourceItem}>
                                    <h4>🕷️ Модель риска</h4>
                                    <p>
                                        Корреляция Пирсона между температурой, влажностью и инцидентами клещевых укусов.
                                        Учитываются тип зоны (город / природа) и эндемичность района.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </>
    );
}
