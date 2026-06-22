import React, { useState, useEffect } from 'react';
import { Head, router } from '@inertiajs/react';
import styles from './Statistics.module.css';

export default function Statistics({
    districtsData = [],
    parksData = [],
    date = 'today',
    pickedDate = null,
    dateLabel = 'Сегодня',
    resolvedDate = null,
    isArchive = false,
    isForecast = false,
    outsideSeason = false,
    seasonRange = { min: '', max: '' },
}) {
    const [sortField, setSortField] = useState('risk');
    const [sortDirection, setSortDirection] = useState('desc');
    const [filteredData, setFilteredData] = useState([]);
    const [highView, setHighView] = useState('parks');
    const [lowView, setLowView] = useState('parks');
    const [fullTableView, setFullTableView] = useState('districts');
    const [calendarValue, setCalendarValue] = useState(pickedDate || resolvedDate || '');

    useEffect(() => {
        setCalendarValue(pickedDate || resolvedDate || '');
    }, [pickedDate, resolvedDate]);

    useEffect(() => {
        const sourceData = fullTableView === 'parks' ? parksData : districtsData;
        const nameField = fullTableView === 'parks' ? 'park' : 'district';

        const sorted = [...sourceData].sort((a, b) => {
            const field = sortField === 'district' ? nameField : sortField;
            let aVal = a[field] ?? 0;
            let bVal = b[field] ?? 0;

            if (field === nameField) {
                aVal = String(aVal).toLowerCase();
                bVal = String(bVal).toLowerCase();
            } else if (typeof aVal === 'string') {
                aVal = parseFloat(aVal) || 0;
                bVal = parseFloat(bVal) || 0;
            }

            if (aVal < bVal) return sortDirection === 'asc' ? -1 : 1;
            if (aVal > bVal) return sortDirection === 'asc' ? 1 : -1;
            return 0;
        });
        setFilteredData(sorted);
    }, [districtsData, parksData, fullTableView, sortField, sortDirection]);

    const getItemsForView = (view) => (view === 'parks' ? parksData : districtsData);

    const getItemLabel = (item, view) => (view === 'parks' ? item.park : item.district);

    const topHighItems = getItemsForView(highView)
        .slice()
        .sort((a, b) => b.risk - a.risk)
        .slice(0, 8);

    const topLowItems = getItemsForView(lowView)
        .slice()
        .sort((a, b) => a.risk - b.risk)
        .slice(0, 8);

    const viewOptions = [
        { value: 'districts', label: 'Районы' },
        { value: 'parks', label: 'Парки' },
    ];

    const getRiskColor = (risk) => {
        if (risk >= 0.8) return '#d32f2f';
        if (risk >= 0.5) return '#f57c00';
        if (risk >= 0.2) return '#fdd835';
        return '#43a047';
    };

    const getRiskLabel = (risk) => {
        if (risk >= 0.8) return 'Критический';
        if (risk >= 0.5) return 'Высокий';
        if (risk >= 0.2) return 'Умеренный';
        return 'Низкий';
    };

    const renderRiskBars = (items, view) => {
        if (items.length === 0) {
            return (
                <p className={styles.chartEmpty}>
                    {view === 'parks'
                        ? 'Нет данных по паркам за выбранный период'
                        : 'Нет данных по районам'}
                </p>
            );
        }

        return items.map((item, index) => (
            <div key={`${view}-${index}`} className={styles.chartBarWrapper}>
                <div className={styles.chartBarLabel}>
                    <span className={styles.chartBarName}>{getItemLabel(item, view)}</span>
                    <span className={styles.chartBarValue}>
                        {(item.risk * 100).toFixed(1)}%
                    </span>
                </div>
                <div className={styles.chartBarTrack}>
                    <div
                        className={styles.chartBarFill}
                        style={{
                            width: `${Math.max(item.risk * 100, 2)}%`,
                            background: getRiskColor(item.risk),
                        }}
                    />
                </div>
                <div className={styles.chartBarMeta}>
                    {view === 'parks' ? (
                        <span>
                            Район: {item.district}
                            {item.is_endemic ? ' · Эндемичный' : ''}
                        </span>
                    ) : (
                        <span>Эндемичный: {item.is_endemic ? 'Да' : 'Нет'}</span>
                    )}
                    <span className={styles.chartBarLevel}>
                        {getRiskLabel(item.risk)}
                    </span>
                </div>
            </div>
        ));
    };

    const handleSort = (field) => {
        if (sortField === field) {
            setSortDirection(prev => prev === 'asc' ? 'desc' : 'asc');
        } else {
            setSortField(field);
            setSortDirection('desc');
        }
    };

    const dateOptions = [
        { value: 'today', label: 'Сегодня' },
        { value: 'yesterday', label: 'Вчера' },
        { value: 'tomorrow', label: 'Завтра' },
    ];

    const handleQuickDate = (value) => {
        router.get('/statistics', { date: value }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleCalendarChange = (event) => {
        const value = event.target.value;
        setCalendarValue(value);

        if (!value) {
            return;
        }

        router.get('/statistics', { picked_date: value }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const endemicCount = districtsData.filter(d => d.is_endemic).length;
    const isQuickDateActive = (value) => date === value && !pickedDate;
    const nameColumnLabel = fullTableView === 'parks' ? 'Парк' : 'Район';

    return (
        <>
            <Head title="Статистика" />

            <div className={styles.pageContainer}>
                <div className={styles.pageHeader}>
                    <h1 className={styles.pageTitle}>
                        <img src="/images/statistics.png" alt="" className={styles.pageTitleIcon} />
                        Статистика
                    </h1>
                    <p className={styles.pageSubtitle}>
                        Анализ рисков и эндемичности по районам
                        {isArchive && !outsideSeason && (
                            <span className={styles.archiveBadge}> · архив</span>
                        )}
                        {isForecast && !outsideSeason && (
                            <span className={styles.archiveBadge}> · прогноз</span>
                        )}
                    </p>
                </div>

                <div className={styles.statsOverview}>
                    <div className={styles.overviewCard}>
                        <span className={styles.overviewValue}>{districtsData.length}</span>
                        <span className={styles.overviewLabel}>Районов с данными</span>
                    </div>
                    <div className={styles.overviewCard}>
                        <span className={styles.overviewValue}>{endemicCount}</span>
                        <span className={styles.overviewLabel}>Эндемичных</span>
                    </div>
                </div>

                <div className={styles.dateFilter}>
                    <span className={styles.dateLabel}>Период:</span>
                    <div className={styles.dateButtons}>
                        {dateOptions.map(opt => (
                            <button
                                key={opt.value}
                                type="button"
                                className={`${styles.dateButton} btn-theme-fixed ${
                                    isQuickDateActive(opt.value) ? styles.dateButtonActive : ''
                                }`}
                                onClick={() => handleQuickDate(opt.value)}
                            >
                                {opt.label}
                            </button>
                        ))}
                    </div>
                    <div className={styles.calendarPicker}>
                        <label htmlFor="picked_date" className={styles.calendarLabel}>
                            или дата:
                        </label>
                        <input
                            id="picked_date"
                            type="date"
                            className={styles.calendarInput}
                            value={calendarValue}
                            min={seasonRange.min || undefined}
                            max={seasonRange.max || undefined}
                            onChange={handleCalendarChange}
                        />
                    </div>
                </div>

                {districtsData.length === 0 ? (
                    <div className={styles.emptyState}>
                        <span>{outsideSeason ? '🍂' : '📭'}</span>
                        <h3>
                            {outsideSeason
                                ? 'Вне сезона активности клещей'
                                : 'Нет данных за выбранный период'}
                        </h3>
                        {outsideSeason ? (
                            <p>
                                Данные доступны только с 1 апреля по 1 ноября — в остальное время
                                клещи не активны.
                            </p>
                        ) : isArchive ? (
                            <>
                                <p>
                                    Нет архивных данных за {resolvedDate}. Обычно они появляются после ночного
                                    переноса вчерашнего расчёта. Запустите вручную:
                                </p>
                                <code className={styles.emptyCode}>php artisan risk:archive-daily</code>
                                <p className={styles.emptyHint}>
                                    Или дождитесь расчёта «Сегодня» (он переносит вчера автоматически).
                                    Для старых дат без снимка:{' '}
                                    <code>php artisan risk:archive-daily --from-api --date=YYYY-MM-DD</code>
                                </p>
                            </>
                        ) : isForecast ? (
                            <>
                                <p>
                                    Прогноз на {resolvedDate} ещё не рассчитан. Запустите:
                                </p>
                                <code className={styles.emptyCode}>php artisan risk:forecast-daily</code>
                                <p className={styles.emptyHint}>
                                    Прогноз обновляется автоматически каждые 3 часа в сезон.
                                </p>
                            </>
                        ) : (
                            <>
                                <p>
                                    Запустите расчёт рисков в контейнере PHP:
                                </p>
                                <code className={styles.emptyCode}>php artisan risk:calculate-daily</code>
                                <p className={styles.emptyHint}>
                                    Убедитесь, что районы загружены:{' '}
                                    <code>php artisan db:seed --class=DistrictsSeeder</code>
                                </p>
                            </>
                        )}
                    </div>
                ) : (
                    <>
                        <div className={styles.chartsGrid}>
                            <div className={styles.chartCard}>
                                <div className={styles.chartHeader}>
                                    <h3 className={styles.chartTitle}>
                                        <img src="/images/caution.png" alt="" className={styles.chartTitleIcon} />
                                        Топ-8 {highView === 'parks' ? 'парков' : 'районов'} с высоким риском
                                    </h3>
                                    <div className={styles.chartToggle}>
                                        {viewOptions.map(opt => (
                                            <button
                                                key={opt.value}
                                                type="button"
                                                className={`${styles.toggleButton} btn-theme-fixed ${
                                                    highView === opt.value ? styles.toggleButtonActive : ''
                                                }`}
                                                onClick={() => setHighView(opt.value)}
                                            >
                                                {opt.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                <div className={styles.chartBars}>
                                    {renderRiskBars(topHighItems, highView)}
                                </div>
                            </div>

                            <div className={styles.chartCard}>
                                <div className={styles.chartHeader}>
                                    <h3 className={styles.chartTitle}>
                                        <img src="/images/election.png" alt="" className={styles.chartTitleIcon} />
                                        Топ-8 {lowView === 'parks' ? 'парков' : 'районов'} с низким риском
                                    </h3>
                                    <div className={styles.chartToggle}>
                                        {viewOptions.map(opt => (
                                            <button
                                                key={opt.value}
                                                type="button"
                                                className={`${styles.toggleButton} btn-theme-fixed ${
                                                    lowView === opt.value ? styles.toggleButtonActive : ''
                                                }`}
                                                onClick={() => setLowView(opt.value)}
                                            >
                                                {opt.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                <div className={styles.chartBars}>
                                    {renderRiskBars(topLowItems, lowView)}
                                </div>
                            </div>
                        </div>

                        <div className={styles.tableSection}>
                            <div className={styles.tableHeader}>
                                <h3 className={styles.tableTitle}>
                                    <img src="/images/statistics2.png" alt="" className={styles.tableTitleIcon} />
                                    Полная статистика по:
                                </h3>
                                <div className={styles.chartToggle}>
                                    {viewOptions.map(opt => (
                                        <button
                                            key={opt.value}
                                            type="button"
                                            className={`${styles.toggleButton} btn-theme-fixed ${
                                                fullTableView === opt.value ? styles.toggleButtonActive : ''
                                            }`}
                                            onClick={() => setFullTableView(opt.value)}
                                        >
                                            {opt.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className={styles.tableWrapper}>
                                <table className={styles.statisticsTable}>
                                    <thead>
                                        <tr>
                                            <th onClick={() => handleSort('district')}>
                                                {nameColumnLabel}
                                                {sortField === 'district' && (
                                                    <span>{sortDirection === 'asc' ? ' ↑' : ' ↓'}</span>
                                                )}
                                            </th>
                                            <th onClick={() => handleSort('risk')}>
                                                Риск укуса
                                                {sortField === 'risk' && (
                                                    <span>{sortDirection === 'asc' ? ' ↑' : ' ↓'}</span>
                                                )}
                                            </th>
                                            <th onClick={() => handleSort('borreliosis')}>
                                                Боррелиоз
                                                {sortField === 'borreliosis' && (
                                                    <span>{sortDirection === 'asc' ? ' ↑' : ' ↓'}</span>
                                                )}
                                            </th>
                                            <th onClick={() => handleSort('encephalitis')}>
                                                Энцефалит
                                                {sortField === 'encephalitis' && (
                                                    <span>{sortDirection === 'asc' ? ' ↑' : ' ↓'}</span>
                                                )}
                                            </th>
                                            <th onClick={() => handleSort('is_endemic')}>
                                                Эндемичный
                                                {sortField === 'is_endemic' && (
                                                    <span>{sortDirection === 'asc' ? ' ↑' : ' ↓'}</span>
                                                )}
                                            </th>
                                            <th>Уровень</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {filteredData.map((item, index) => (
                                            <tr key={index} className={styles.tableRow}>
                                                <td className={styles.tableDistrict}>
                                                    <span className={styles.districtDot} />
                                                    {fullTableView === 'parks' ? item.park : item.district}
                                                </td>
                                                <td className={styles.tableRisk}>
                                                    {(item.risk * 100).toFixed(1)}%
                                                </td>
                                                <td>{item.borreliosis_risk}</td>
                                                <td>{item.encephalitis_risk}</td>
                                                <td>
                                                    <span className={item.is_endemic ? styles.endemicYes : styles.endemicNo}>
                                                        {item.is_endemic ? '⚠️ Да' : '✅ Нет'}
                                                    </span>
                                                </td>
                                                <td>
                                                    <span className={`${styles.levelBadge} ${
                                                        item.risk >= 0.8 ? styles.levelCritical :
                                                        item.risk >= 0.5 ? styles.levelHigh :
                                                        item.risk >= 0.2 ? styles.levelModerate :
                                                        styles.levelLow
                                                    }`}>
                                                        {getRiskLabel(item.risk)}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className={styles.tableFooter}>
                                <span>
                                    Всего {fullTableView === 'parks' ? 'парков' : 'районов'}: {filteredData.length}
                                </span>
                                <span className={styles.tableUpdate}>
                                    Дата: {resolvedDate || dateLabel}
                                </span>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}
