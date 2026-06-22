import React, { useState, useEffect } from 'react';
import { Head } from '@inertiajs/react';
import styles from './TickProtection.module.css';

// Компонент аккордеона
const AccordionItem = ({ title, titleIcon, children, isOpen, onToggle, id }) => {
    return (
        <div className={styles.accordionItem} id={id}>
            <button
                className={`${styles.accordionHeader} btn-theme-fixed`}
                onClick={onToggle}
                aria-expanded={isOpen}
            >
                <span className={styles.accordionTitle}>
                    {titleIcon && (
                        <img src={titleIcon} alt="" className={styles.accordionTitleIcon} />
                    )}
                    {title}
                </span>
                <span className={`${styles.accordionIcon} ${isOpen ? styles.accordionIconOpen : ''}`}>
                    {isOpen ? '−' : '+'}
                </span>
            </button>
            <div className={`${styles.accordionContent} ${isOpen ? styles.accordionContentOpen : ''}`}>
                <div className={styles.accordionBody}>
                    {children}
                </div>
            </div>
        </div>
    );
};

// Основной компонент страницы
const TickProtection = () => {
    const [openItems, setOpenItems] = useState({
        mapQuestions: false,
        precautions: false,
        biteAlgorithm: false,
        diseases: false,
        vaccination: false,
    });

    const toggleItem = (key) => {
        setOpenItems(prev => ({
            ...prev,
            [key]: !prev[key]
        }));
    };

    useEffect(() => {
        if (window.location.hash === '#precautions') {
            setOpenItems(prev => ({ ...prev, precautions: true }));
        }
    }, []);

    return (
        <>
            <Head title="Угроза и защита" />

            <div className={styles.pageContainer}>
                {/* Заголовок страницы */}
                <div className={styles.pageHeader}>
                    <h1 className={styles.pageTitle}>Угроза и защита</h1>
                    <p className={styles.pageSubtitle}>
                        Информация о рисках заражения клещевыми инфекциями и мерах профилактики
                    </p>
                    <div className={styles.pageBadge}>
                        <img src="/images/mite.png" alt="" className={styles.pageBadgeIcon} />
                        <span>Сезон активности: апрель — ноябрь</span>
                    </div>
                </div>

                {/* Контейнер для аккордеона */}
                <div className={styles.accordionContainer}>
                    
                    {/* Блок 1: Вопросы по карте */}
                    <AccordionItem
                        title="Вопросы по карте"
                        titleIcon="/images/question.png"
                        isOpen={openItems.mapQuestions}
                        onToggle={() => toggleItem('mapQuestions')}
                    >
                        <div className={styles.questionBlock}>
                            <div className={styles.question}>
                                <h4>Что делать, если я нахожусь в «красной» зоне на карте?</h4>
                                <p>
                                    «Красная» зона на карте означает <strong>высокий риск</strong> заражения 
                                    клещевым энцефалитом или боррелиозом (эндемичная территория). Это требует 
                                    повышенного внимания и соблюдения следующих мер:
                                </p>
                                <ul>
                                    <li><strong>Одежда:</strong> Носите светлую одежду, полностью закрывающую тело. 
                                    Брюки заправляйте в носки, рубашку — в брюки.</li>
                                    <li><strong>Осмотр:</strong> Проводите тщательный само- и взаимоосмотр каждые 
                                    15-20 минут во время прогулки и сразу после возвращения домой.</li>
                                    <li><strong>Защита:</strong> Используйте акарицидные (убивающие) или репеллентные 
                                    (отпугивающие) средства, обрабатывая одежду согласно инструкции.</li>
                                    <li><strong>Вакцинация:</strong> Если вы часто бываете в «красных» зонах, 
                                    рекомендуется сделать прививку от клещевого энцефалита.</li>
                                </ul>
                            </div>

                            <div className={styles.question}>
                                <h4>Почему у меня (в моем районе) прогноз «низкий», а рядом «высокий»?</h4>
                                <p>
                                    Это связано с <strong>локальными особенностями</strong> местности. 
                                    Активность клещей сильно зависит от микроклимата и биотопа:
                                </p>
                                <ul>
                                    <li>В одном районе может быть парк с высокой травой и влажностью 
                                    (идеальные условия для клещей).</li>
                                    <li>Через дорогу — сухой и вытоптанный газон, где клещи не выживают.</li>
                                </ul>
                                <p>
                                    Поэтому прогноз может различаться даже в пределах одного населенного пункта.
                                </p>
                            </div>

                            <div className={styles.question}>
                                <h4>Насколько точен прогноз на карте?</h4>
                                <p>
                                    Прогноз строится на основе <strong>математической модели</strong>, 
                                    которая учитывает:
                                </p>
                                <ul>
                                    <li>Метеорологические параметры (температура, влажность)</li>
                                    <li>Эпидемиологические параметры (эндемичность, количество укусов в прошлом)</li>
                                </ul>
                                <p>
                                    Это прогностическая модель, дающая <strong>вероятность</strong>. Она не может 
                                    гарантировать отсутствие клеща в «зеленой» зоне, но указывает на значительно 
                                    меньший риск по сравнению с «красной».
                                </p>
                            </div>

                            <div className={styles.question}>
                                <h4>Влияет ли время суток на активность клещей?</h4>
                                <p>
                                    Да. Клещи наиболее активны в <strong>утренние и вечерние</strong> часы, 
                                    когда нет палящего солнца. После дождя их активность также возрастает. 
                                    В жаркий полдень они обычно менее активны и прячутся в подстилке.
                                </p>
                            </div>
                        </div>
                    </AccordionItem>

                    {/* Блок 2: Меры предосторожности */}
                    <AccordionItem
                        id="precautions"
                        title="Меры предосторожности"
                        titleIcon="/images/measures.png"
                        isOpen={openItems.precautions}
                        onToggle={() => toggleItem('precautions')}
                    >
                        <div className={styles.precautionsBlock}>
                            {/* Эфирные масла */}
                            <section className={styles.precautionsSection}>
                                <h3>🌸 Эфирные масла и природные репелленты</h3>
                                <p>
                                    Клещей отпугивают <strong>резкие запахи</strong>. Эфирные масла 
                                    <strong> лаванды, цитронеллы, гвоздики, эвкалипта, мяты и чайного дерева</strong> 
                                    обладают природными репеллентными свойствами.
                                </p>
                                <div className={styles.oilGrid}>
                                    <div className={styles.oilCard}>
                                        <span className={styles.oilEmoji}>🌿</span>
                                        <span>Лаванда</span>
                                    </div>
                                    <div className={styles.oilCard}>
                                        <span className={styles.oilEmoji}>🍋</span>
                                        <span>Цитронелла</span>
                                    </div>
                                    <div className={styles.oilCard}>
                                        <span className={styles.oilEmoji}>🌲</span>
                                        <span>Эвкалипт</span>
                                    </div>
                                    <div className={styles.oilCard}>
                                        <span className={styles.oilEmoji}>🌱</span>
                                        <span>Мята</span>
                                    </div>
                                    <div className={styles.oilCard}>
                                        <span className={styles.oilEmoji}>🪵</span>
                                        <span>Чайное дерево</span>
                                    </div>
                                    <div className={styles.oilCard}>
                                        <span className={styles.oilEmoji}>🕊️</span>
                                        <span>Гвоздика</span>
                                    </div>
                                </div>
                                <div className={styles.tipBox}>
                                    <strong>💡 Совет:</strong> Можно приготовить спрей: 10-15 капель масла 
                                    смешать с водой и обработать одежду перед прогулкой. Однако помните, что 
                                    натуральные средства менее эффективны и требуют более частого обновления, 
                                    чем химические репелленты.
                                </div>
                            </section>

                            {/* Таблица средств защиты */}
                            <section className={styles.precautionsSection}>
                                <h3>🧪 Химические средства защиты</h3>
                                <p>
                                    Для Москвы и области, где плотность клещей высокая, рекомендуется 
                                    использовать <strong>акарицидные</strong> средства для обработки верхней одежды.
                                </p>
                                <div className={styles.tableWrapper}>
                                    <table className={styles.precautionsTable}>
                                        <thead>
                                            <tr>
                                                <th>Тип средства</th>
                                                <th>Действие</th>
                                                <th>Для кого</th>
                                                <th>Примеры</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td><strong>Акарицидные</strong></td>
                                                <td>Убивают клещей при контакте</td>
                                                <td>Для обработки одежды</td>
                                                <td>Спреи на основе альфациперметрина</td>
                                            </tr>
                                            <tr>
                                                <td><strong>Репеллентные</strong></td>
                                                <td>Отпугивают клещей</td>
                                                <td>Для кожи и одежды</td>
                                                <td>Средства с ДЭТА, IR3535</td>
                                            </tr>
                                            <tr>
                                                <td><strong>Акарицидно-репеллентные</strong></td>
                                                <td>Отпугивают и убивают</td>
                                                <td>Для одежды</td>
                                                <td>Комбинированные средства</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </section>

                            {/* Одежда и экипировка */}
                            <section className={styles.precautionsSection}>
                                <h3>👕 Одежда и экипировка</h3>
                                <p>
                                    Согласно <strong>ГОСТ Р 12.4.296-2013</strong>, специальная одежда для 
                                    защиты от иксодовых клещей должна обеспечивать механический барьер 
                                    и/или иметь химическую обработку.
                                </p>
                                <div className={styles.equipmentList}>
                                    <div className={styles.equipmentItem}>
                                        <span>👕</span>
                                        <div>
                                            <strong>Светлая одежда</strong>
                                            <p>На светлой ткани легче заметить клеща</p>
                                        </div>
                                    </div>
                                    <div className={styles.equipmentItem}>
                                        <span>🧦</span>
                                        <div>
                                            <strong>Брюки заправлены в носки</strong>
                                            <p>Создает механический барьер для клещей</p>
                                        </div>
                                    </div>
                                    <div className={styles.equipmentItem}>
                                        <span>👔</span>
                                        <div>
                                            <strong>Рубашка заправлена в брюки</strong>
                                            <p>Препятствует заползанию клещей под одежду</p>
                                        </div>
                                    </div>
                                    <div className={styles.equipmentItem}>
                                        <span>🧢</span>
                                        <div>
                                            <strong>Головной убор</strong>
                                            <p>Защищает от заползания на шею и за воротник</p>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            {/* Действия при обнаружении */}
                            <section className={styles.precautionsSection}>
                                <h3>⚠️ Действия при обнаружении клеща на одежде</h3>
                                <div className={styles.alertBox}>
                                    <ol>
                                        <li><strong>Не паниковать.</strong> Паника мешает действовать рационально.</li>
                                        <li><strong>Не давить клеща руками!</strong> Это может привести к заражению через микротрещины на коже.</li>
                                        <li><strong>Аккуратно снять</strong> с помощью пинцета или специального инструмента.</li>
                                        <li><strong>Поместить в герметичную банку</strong> (во влажный ватный диск) для анализа.</li>
                                        <li><strong>При возможности — сдать на анализ</strong> в лабораторию.</li>
                                    </ol>
                                </div>
                            </section>
                        </div>
                    </AccordionItem>

                    {/* Блок 3: Алгоритм действий при укусе */}
                    <AccordionItem
                        title="Алгоритм действий при укусе"
                        titleIcon="/images/prioritization.png"
                        isOpen={openItems.biteAlgorithm}
                        onToggle={() => toggleItem('biteAlgorithm')}
                    >
                        <div className={styles.algorithmBlock}>
                            <div className={styles.stepsContainer}>
                                <div className={styles.step}>
                                    <div className={styles.stepNumber}>1</div>
                                    <div className={styles.stepContent}>
                                        <h4>Не паниковать</h4>
                                        <p>Паника мешает рациональным действиям. Сохраняйте спокойствие.</p>
                                    </div>
                                </div>

                                <div className={styles.step}>
                                    <div className={styles.stepNumber}>2</div>
                                    <div className={styles.stepContent}>
                                        <h4>Удалить клеща</h4>
                                        <p>
                                            Используйте <strong>специальный инструмент</strong> (клещедер) или 
                                            <strong>нитку</strong>. Захватите клеща как можно ближе к коже и 
                                            <strong>вращательными движениями</strong> извлеките его.
                                        </p>
                                        <div className={styles.tipBox}>
                                            <strong>⚠️ Важно:</strong> Не выдергивайте клеща резко — это может привести 
                                            к отрыву головки и оставлению ее в коже.
                                        </div>
                                    </div>
                                </div>

                                <div className={styles.step}>
                                    <div className={styles.stepNumber}>3</div>
                                    <div className={styles.stepContent}>
                                        <h4>Продезинфицировать место укуса</h4>
                                        <p>
                                            Обработайте ранку <strong>йодом, спиртом</strong> или 
                                            <strong>одеколоном</strong>.
                                        </p>
                                    </div>
                                </div>

                                <div className={styles.step}>
                                    <div className={styles.stepNumber}>4</div>
                                    <div className={styles.stepContent}>
                                        <h4>Сохранить клеща</h4>
                                        <p>
                                            Поместите клеща во <strong>влажный ватный диск</strong> и 
                                            <strong>герметичную банку</strong>. В таком виде отнесите в 
                                            лабораторию для исследования на возбудителей.
                                        </p>
                                    </div>
                                </div>

                                <div className={styles.step}>
                                    <div className={styles.stepNumber}>5</div>
                                    <div className={styles.stepContent}>
                                        <h4>Обратиться к врачу</h4>
                                        <p>
                                            Незамедлительно обратитесь в <strong>травмпункт</strong> или другое 
                                            медицинское учреждение. Врач может назначить экстренную профилактику 
                                            (введение иммуноглобулина) в случае высокого риска заражения энцефалитом.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            {/* Вопрос про ползание */}
                            <div className={styles.question}>
                                <h4>Можно ли заразиться, если клещ ползал по телу, но не кусал?</h4>
                                <p>
                                    <strong>Да, риск есть.</strong> Хотя основной путь заражения — через укус, 
                                    вирус энцефалита или боррелии могут попасть в кровь через 
                                    <strong>микротрещины на коже</strong>, если вы раздавите клеща или расчешете 
                                    место, где он ползал.
                                </p>
                                <div className={styles.alertBox}>
                                    <strong>⚠️ Важно:</strong> Никогда не давите клещей на себе. Снимайте их 
                                    аккуратно с помощью пинцета или специальных инструментов.
                                </div>
                            </div>
                        </div>
                    </AccordionItem>

                    {/* Блок 4: Боррелиоз и Энцефалит */}
                    <AccordionItem
                        title="Что такое Боррелиоз и Энцефалит?"
                        titleIcon="/images/virus.png"
                        isOpen={openItems.diseases}
                        onToggle={() => toggleItem('diseases')}
                    >
                        <div className={styles.diseasesBlock}>
                            <div className={styles.diseaseCard}>
                                <div className={styles.diseaseHeader}>
                                    <h3>Клещевой вирусный энцефалит (КВЭ)</h3>
                                    <span className={`${styles.diseaseBadge} ${styles.badgeDanger}`}>Опасное</span>
                                </div>
                                <div className={styles.diseaseContent}>
                                    <p>
                                        <strong>Возбудитель:</strong> Вирус из рода Flavivirus. Поражает 
                                        <strong>серое вещество головного мозга</strong> (энцефалит) и его оболочки 
                                        (менингит).
                                    </p>
                                    <div className={styles.diseaseDetail}>
                                        <h4>Симптомы</h4>
                                        <ul>
                                            <li><strong>Инкубационный период:</strong> 1-30 дней (в среднем 7-14)</li>
                                            <li><strong>Острое начало:</strong> резкий подъем температуры до 38-39°C</li>
                                            <li><strong>Сильная головная боль, тошнота, мышечные боли</strong></li>
                                            <li>Заболевание может привести к <strong>инвалидизации и смерти</strong></li>
                                        </ul>
                                    </div>
                                    <div className={styles.diseaseDetail}>
                                        <h4>Пути заражения</h4>
                                        <ul>
                                            <li><strong>Трансмиссивный:</strong> укус зараженного клеща</li>
                                            <li><strong>Алиментарный:</strong> употребление сырого молока 
                                            инфицированных коз и коров</li>
                                        </ul>
                                    </div>
                                    <div className={styles.tipBox}>
                                        <strong>💡 Важно:</strong> Энцефалит — это тяжелое заболевание, 
                                        от которого <strong>существует вакцина</strong>. Прививка — самый 
                                        надежный способ защиты.
                                    </div>
                                </div>
                            </div>

                            <div className={styles.diseaseCard}>
                                <div className={styles.diseaseHeader}>
                                    <h3>Иксодовый клещевой боррелиоз (ИКБ, болезнь Лайма)</h3>
                                    <span className={`${styles.diseaseBadge} ${styles.badgeWarning}`}>Опасное</span>
                                </div>
                                <div className={styles.diseaseContent}>
                                    <p>
                                        <strong>Возбудитель:</strong> Бактерии рода <strong>Borrelia</strong>.
                                    </p>
                                    <div className={styles.diseaseDetail}>
                                        <h4>Симптомы</h4>
                                        <ul>
                                            <li><strong>Инкубационный период:</strong> 3-45 дней</li>
                                            <li>В 70% случаев на месте укуса появляется 
                                            <strong>кольцевидная покраснение</strong> (мигрирующая эритема), 
                                            которая увеличивается в размерах</li>
                                            <li>Сопровождается лихорадкой, болью в суставах и мышцах</li>
                                            <li>При отсутствии лечения поражает <strong>суставы, сердце 
                                            и нервную систему</strong></li>
                                        </ul>
                                    </div>
                                    <div className={styles.diseaseDetail}>
                                        <h4>Путь заражения</h4>
                                        <ul>
                                            <li><strong>Только</strong> через укус зараженного клеща</li>
                                        </ul>
                                    </div>
                                    <div className={styles.tipBox}>
                                        <strong>💡 Важно:</strong> Боррелиоз хорошо лечится антибиотиками на 
                                        ранних стадиях. При появлении характерной эритемы 
                                        <strong>немедленно обратитесь к врачу</strong>.
                                    </div>
                                </div>
                            </div>

                            <div className={styles.infoBox}>
                                <h4>📚 Источники информации</h4>
                                <ul>
                                    <li>ГОСТ Р 12.4.296-2013 «Средства индивидуальной защиты от иксодовых клещей»</li>
                                    <li>СанПиН 3.1.2.3312-15 «Профилактика клещевого вирусного энцефалита»</li>
                                    <li>Методические рекомендации Минздрава РФ</li>
                                </ul>
                            </div>
                        </div>
                    </AccordionItem>

                    {/* Блок 5: Прививки */}
                    <AccordionItem
                        title="Прививки (для людей и животных)"
                        titleIcon="/images/vaccine.png"
                        isOpen={openItems.vaccination}
                        onToggle={() => toggleItem('vaccination')}
                    >
                        <div className={styles.vaccinationBlock}>
                            <div className={styles.vaccinationSection}>
                                <div className={styles.vaccinationHeader}>
                                    <h3>Для людей</h3>
                                </div>
                                <p>
                                    Вакцинация — <strong>самая надежная защита</strong> от клещевого энцефалита. 
                                    По данным ВОЗ и Минздрава РФ, вакцина эффективна в 95-98% случаев.
                                </p>
                                <div className={styles.vaccinationDetail}>
                                    <h4>Схема вакцинации</h4>
                                    <ul>
                                        <li>
                                            <strong>Стандартный курс:</strong> две прививки с интервалом 
                                            <strong>от 1 до 7 месяцев</strong>
                                        </li>
                                        <li>
                                            <strong>Оптимальное время:</strong> начинать вакцинацию осенью, 
                                            вторую прививку делать весной
                                        </li>
                                        <li>
                                            <strong>Важно:</strong> вторая прививка должна быть сделана 
                                            <strong>не позднее чем за 14 дней</strong> до выхода в лес
                                        </li>
                                        <li>
                                            <strong>Ревакцинация:</strong> проводится <strong>каждые 3 года</strong>
                                        </li>
                                    </ul>
                                </div>
                                <div className={styles.vaccinationDetail}>
                                    <h4>Зарегистрированные вакцины в РФ</h4>
                                    <p className={styles.vaccineList}>
                                        <span className={styles.vaccineTag}>Клещ-Э-Вак</span>
                                        <span className={styles.vaccineTag}>ЭнцеВир</span>
                                        <span className={styles.vaccineTag}>ЭнцеВир Нео детский</span>
                                        <span className={styles.vaccineTag}>
                                            Вакцина клещевого энцефалита культуральная очищенная концентрированная 
                                            инактивированная сухая
                                        </span>
                                    </p>
                                    <p className={styles.smallNote}>
                                        * Все вакцины зарегистрированы в Госреестре Минздрава РФ
                                    </p>
                                </div>
                                <div className={styles.tipBox}>
                                    <strong>💡 Важно:</strong> Вакцинация показана всем, кто проживает в 
                                    эндемичных регионах или выезжает в них в весенне-летний период. 
                                    <strong>Прививки можно делать с 3 лет</strong>.
                                </div>
                            </div>

                            <div className={styles.vaccinationSection}>
                                <div className={styles.vaccinationHeader}>
                                    <h3>Для собак и кошек</h3>
                                </div>
                                <p>
                                    <strong>Специфической вакцины</strong> от клещевого энцефалита для собак 
                                    <strong> не существует</strong>. Защита строится на профилактике укусов 
                                    с помощью акарицидных препаратов.
                                </p>
                                <div className={styles.vaccinationDetail}>
                                    <h4>Средства защиты для собак</h4>
                                    <div className={styles.petProtectionGrid}>
                                        <div className={styles.petProtectionItem}>
                                            <span>💧</span>
                                            <div>
                                                <strong>Капли на холку</strong>
                                                <p>Адвантикс, Фронтлайн, Бравекто</p>
                                            </div>
                                        </div>
                                        <div className={styles.petProtectionItem}>
                                            <span>🔴</span>
                                            <div>
                                                <strong>Ошейники</strong>
                                                <p>Форесто, Килтикс</p>
                                            </div>
                                        </div>
                                        <div className={styles.petProtectionItem}>
                                            <span>💊</span>
                                            <div>
                                                <strong>Таблетки</strong>
                                                <p>Бравекто, Симпарика, Нексгард</p>
                                            </div>
                                        </div>
                                        <div className={styles.petProtectionItem}>
                                            <span>🧴</span>
                                            <div>
                                                <strong>Спреи</strong>
                                                <p>Фронтлайн, Барс</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div className={styles.vaccinationDetail}>
                                    <h4>График обработок</h4>
                                    <ul>
                                        <li>
                                            В Москве и области сезон клещей длится с 
                                            <strong>апреля по ноябрь</strong>
                                        </li>
                                        <li>
                                            Обработку важно начинать, когда температура поднимается 
                                            <strong>выше +5°C</strong>
                                        </li>
                                        <li>
                                            Продолжать обработки <strong>до устойчивых заморозков</strong>
                                        </li>
                                        <li>
                                            Некоторые ветеринары рекомендуют <strong>круглогодичную защиту</strong> 
                                            в городских условиях
                                        </li>
                                    </ul>
                                </div>
                                <div className={styles.tipBox}>
                                    <strong>💡 Важно:</strong> Не забывайте регулярно осматривать питомца 
                                    после прогулок, особенно в местах с высокой травой и кустарниками.
                                </div>
                            </div>

                            <div className={styles.infoBox}>
                                <h4>📚 Источники информации</h4>
                                <ul>
                                    <li>ГОСТ Р 12.4.296-2013 «Средства индивидуальной защиты от иксодовых клещей»</li>
                                    <li>СанПиН 3.1.2.3312-15 «Профилактика клещевого вирусного энцефалита»</li>
                                    <li>Рекомендации ВОЗ по вакцинации против клещевого энцефалита</li>
                                    <li>Методические рекомендации Роспотребнадзора</li>
                                </ul>
                            </div>
                        </div>
                    </AccordionItem>

                </div>
            </div>
        </>
    );
};

export default TickProtection;