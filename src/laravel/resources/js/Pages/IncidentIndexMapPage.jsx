import React, { useEffect, useRef, useState } from 'react';
import maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import { router } from '@inertiajs/react';

export default function IncidentIndexMapPage({ incidents }) {
  const mapContainer = useRef(null);
  const map = useRef(null);
  const markersRef = useRef([]);
  const [airQualityData, setAirQualityData] = useState(null);
  const [windData, setWindData] = useState(null);
  const [loading, setLoading] = useState(false);
  const [selectedPoint, setSelectedPoint] = useState(null);
  const [showAirQualityLevel, setShowAirQualityLevel] = useState(true);
  const [showAqiColor, setShowAqiColor] = useState(true);
  const [showWind, setShowWind] = useState(true);
  const [showTickForecast, setShowTickForecast] = useState(false);
  const [tickForecast, setTickForecast] = useState([]);
  const [selectedHour, setSelectedHour] = useState(12);
  const [selectedDateIndex, setSelectedDateIndex] = useState(0);
  const [loadingForecast, setLoadingForecast] = useState(false);
  const [mapScale, setMapScale] = useState(100); //стандартный размер
  // Функция удаления инцидента
  const deleteIncident = async (incidentId, event) => {
    if (event) event.stopPropagation();
    if (!confirm('Вы уверены, что хотите удалить инцидент?')) return;

    try {
      const response = await fetch(`/incidents/${incidentId}`, {
        method: 'DELETE',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
        }
      });

      if (response.ok) {
        router.visit('/incidents', {
          preserveScroll: true,
          preserveState: false,
          onSuccess: () => console.log('Инцидент удалён')
        });
      } else {
        console.error('Ошибка удаления');
      }
    } catch (error) {
      console.error('Ошибка сети:', error);
    }
  };

  // Функция получения данных о качестве воздуха и ветре
  const fetchDataByCoordinates = async (lat, lon, incident = null, event = null) => {
    if (event) {
      event.stopPropagation();
      event.preventDefault();
    }

    setLoading(true);
    try {
      const [airRes, weatherRes] = await Promise.all([
        fetch(`https://air-quality-api.open-meteo.com/v1/air-quality?latitude=${lat}&longitude=${lon}&hourly=pm2_5,pm10&timezone=auto&forecast_days=1`),
        fetch(`https://api.open-meteo.com/v1/forecast?latitude=${lat}&longitude=${lon}&current_weather=true&hourly=winddirection_10m,windspeed_10m&timezone=auto`)
      ]);

      const airData = await airRes.json();
      const weatherData = await weatherRes.json();

      setAirQualityData({
        pm25: airData.hourly?.pm2_5?.[0],
        pm10: airData.hourly?.pm10?.[0],
        latitude: lat,
        longitude: lon
      });

      setShowTickForecast(false);
      setTickForecast([]);

      setWindData({
        direction: weatherData.current_weather?.winddirection || weatherData.hourly?.winddirection_10m?.[0] || 0,
        speed: weatherData.current_weather?.windspeed || weatherData.hourly?.windspeed_10m?.[0] || 0
      });

      setSelectedPoint(incident ? {
        type: 'incident',
        id: incident.id,
        coordinates: [lon, lat],
        name: incident.anamnesis || 'Инцидент',
        address: incident.address
      } : {
        type: 'location',
        coordinates: [lon, lat],
        name: `Координаты: ${lat.toFixed(4)}, ${lon.toFixed(4)}`
      });
    } catch (error) {
      console.error('Ошибка загрузки данных:', error);
      setAirQualityData(null);
      setWindData(null);
    } finally {
      setLoading(false);
    }
  };

  const fetchTickForecast = async (lat, lon) => {
    setLoadingForecast(true);
    setShowTickForecast(true);
    try {
      const response = await fetch(`/tick-forecast/${lat}/${lon}`);
      const data = await response.json();
      if (data.success) {
        setTickForecast(data.data);
      } else {
        console.error('API вернул ошибку:', data.message);
        setTickForecast([]);
      }
    } catch (error) {
      console.error('Ошибка загрузки прогноза клещей:', error);
      setTickForecast([]);
    } finally {
      setLoadingForecast(false);
    }
  };

  // Инициализация карты
  useEffect(() => {
    if (map.current) return;

    const defaultCenter = [37.6173, 55.7558];

    map.current = new maplibregl.Map({
      container: mapContainer.current,
      style: {
        version: 8,
        sources: {
          'osm': {
            type: 'raster',
            tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
            tileSize: 256,
            attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
          }
        },
        layers: [{
          id: 'osm',
          type: 'raster',
          source: 'osm'
        }]
      },
      center: defaultCenter,
      zoom: 10
    });

    map.current.addControl(new maplibregl.NavigationControl(), 'top-right');

    map.current.on('click', (e) => {
      e.originalEvent?.stopPropagation();
      const { lng, lat } = e.lngLat;
      fetchDataByCoordinates(lat, lng);
    });

    map.current.on('mouseenter', () => {
      map.current.getCanvas().style.cursor = 'crosshair';
    });

    map.current.on('mouseleave', () => {
      map.current.getCanvas().style.cursor = '';
    });

    map.current.on('load', () => {
      if (!incidents || incidents.length === 0) return;

      incidents.forEach(incident => {
        if (!incident.location?.coordinates) return;

        // Создаем маркер без предварительного popup
        const marker = new maplibregl.Marker({ color: '#ff4444' })
          .setLngLat([incident.location.coordinates[0], incident.location.coordinates[1]])
          .addTo(map.current);

        // Добавляем обработчик клика на маркер
        marker.getElement().addEventListener('click', (e) => {
          e.stopPropagation();
          e.preventDefault();

          const lat = incident.location.coordinates[1];
          const lon = incident.location.coordinates[0];

          // Загружаем данные о качестве воздуха
          fetchDataByCoordinates(lat, lon, incident, e);

          // Формируем содержимое popup с двумя кнопками
          const popupContent = `
            <div style="font-family: system-ui, sans-serif; min-width: 220px;">
              <div style="margin-bottom: 8px;">
                <strong style="font-size: 14px; display: block; margin-bottom: 4px;">${incident.anamnesis || 'Нет описания'}</strong>
                ${incident.address ? `<small style="color: #666; display: block;">📍 ${incident.address}</small>` : ''}
                <small style="color: #999; display: block; margin-top: 4px;">🕒 ${new Date(incident.created_at).toLocaleString()}</small>
              </div>
              <div style="display: flex; gap: 8px; margin-top: 10px; padding-top: 8px; border-top: 1px solid #e0e0e0;">
                <button
                  id="air-quality-btn-${incident.id}"
                  data-lat="${lat}"
                  data-lon="${lon}"
                  data-name="${incident.anamnesis || 'Инцидент'}"
                  style="flex: 1; padding: 6px 12px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: 500; transition: transform 0.2s;"
                  onmouseover="this.style.transform='scale(1.02)'"
                  onmouseout="this.style.transform='scale(1)'"
                >
                  Качество воздуха
                </button>
                <button
                  id="delete-incident-btn-${incident.id}"
                  data-id="${incident.id}"
                  style="flex: 1; padding: 6px 12px; background: #ff4444; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: 500; transition: transform 0.2s;"
                  onmouseover="this.style.transform='scale(1.02)'"
                  onmouseout="this.style.transform='scale(1)'"
                >
                  🗑️ Удалить
                </button>
              </div>
            </div>
          `;

          // Получаем существующий popup или создаем новый
          let markerPopup = marker.getPopup();

          if (markerPopup) {
            // Обновляем содержимое существующего popup
            markerPopup.setHTML(popupContent);
            // Если popup закрыт - открываем
            if (!markerPopup.isOpen()) {
              marker.togglePopup();
            }
          } else {
            // Создаем новый popup и привязываем к маркеру
            const newPopup = new maplibregl.Popup({
              offset: 25,
              closeButton: true,
              closeOnClick: false,
              maxWidth: '280px'
            }).setHTML(popupContent);
            marker.setPopup(newPopup);
            marker.togglePopup();
          }

          // Добавляем обработчики кнопок после отрисовки popup
          setTimeout(() => {
            const airBtn = document.getElementById(`air-quality-btn-${incident.id}`);
            const deleteBtn = document.getElementById(`delete-incident-btn-${incident.id}`);

            if (airBtn) {
              // Удаляем старый обработчик, чтобы не накапливать
              const newAirBtn = airBtn.cloneNode(true);
              airBtn.parentNode.replaceChild(newAirBtn, airBtn);

              newAirBtn.addEventListener('click', (btnEvent) => {
                btnEvent.stopPropagation();
                btnEvent.preventDefault();
                const lat = parseFloat(newAirBtn.dataset.lat);
                const lon = parseFloat(newAirBtn.dataset.lon);
                const name = newAirBtn.dataset.name;
                fetchDataByCoordinates(lat, lon, { ...incident, anamnesis: name }, btnEvent);
              });
            }

            if (deleteBtn) {
              // Удаляем старый обработчик
              const newDeleteBtn = deleteBtn.cloneNode(true);
              deleteBtn.parentNode.replaceChild(newDeleteBtn, deleteBtn);

              newDeleteBtn.addEventListener('click', (btnEvent) => {
                btnEvent.stopPropagation();
                btnEvent.preventDefault();
                const id = parseInt(newDeleteBtn.dataset.id);
                deleteIncident(id, btnEvent);
              });
            }
          }, 150);
        });

        markersRef.current.push(marker);
      });
    });

    return () => {
      if (map.current) map.current.remove();
    };
  }, [incidents]);
  
  // Функции для отображения AQI и ветра
  const getAQIColor = (pm25) => {
    if (!pm25) return '#999';
    if (pm25 <= 12) return '#08c708';
    if (pm25 <= 35.4) return '#d1d109';
    if (pm25 <= 55.4) return '#db6d00';
    return '#c20303';
  };

  const getWindDirection = (degrees) => {
    const directions = ['С', 'СВ', 'В', 'ЮВ', 'Ю', 'ЮЗ', 'З', 'СЗ'];
    return directions[Math.round(degrees / 45) % 8];
  };

  const getAirQualityLevel = (pm25) => {
    if (!pm25) return 'Нет данных';
    if (pm25 <= 12) return '';
    if (pm25 <= 35.4) return '';
    if (pm25 <= 55.4) return '';
    return '';
  };

  return (
    <div style={{ position: 'relative', width: '100%', height: '100vh' }}>
      <div style={{
        width: '100%',
        height: '100%',
        display: 'flex',
        justifyContent: 'center',
        alignItems: 'center',
        overflow: 'auto',
        background: '#f0f0f0'
      }}>
        <div
          ref={mapContainer}
          style={{
            width: `${mapScale}%`,
            height: `${mapScale}%`,
            transition: 'width 0.2s ease, height 0.2s ease',
            boxShadow: mapScale !== 100 ? '0 4px 12px rgba(0,0,0,0.15)' : 'none',
            borderRadius: mapScale !== 100 ? '8px' : '0',
            overflow: 'hidden'
          }}
        />
      </div>

      {/* Инфопанель качества воздуха */}
      {(airQualityData || windData || loading) && (
        <div style={{
          position: 'absolute',
          top: '20px',
          right: '20px',
          background: 'white',
          borderRadius: '12px',
          padding: '15px',
          boxShadow: '0 2px 10px rgba(0,0,0,0.2)',
          zIndex: 1000,
          minWidth: '250px',
          fontFamily: 'system-ui, sans-serif',
          maxHeight: '80vh',
          overflowY: 'auto'
        }}>
          {selectedPoint && (
            <div style={{
              marginBottom: '15px',
              paddingBottom: '10px',
              borderBottom: '1px solid #e0e0e0',
              fontSize: '14px',
              color: '#666'
            }}>
              <strong style={{ color: '#333' }}>📍 Выбрано:</strong><br />
              <span style={{ fontSize: '13px' }}>{selectedPoint.name}</span>
              {selectedPoint.address && (
                <div style={{ fontSize: '12px', marginTop: '4px', color: '#888' }}>
                  {selectedPoint.address}
                </div>
              )}
            </div>
          )}

          {loading ? (
            <div style={{ textAlign: 'center', padding: '20px' }}>
              <div>⏳ Загрузка данных...</div>
            </div>
          ) : (
            <>
              {showAirQualityLevel && (
                <>
                  <h3 style={{ margin: '0 0 10px 0', fontSize: '16px' }}>Качество воздуха</h3>
                  {airQualityData ? (
                    <div style={{ marginBottom: '15px' }}>
                      <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '8px' }}>
                        <span>PM2.5</span>
                        <span style={{ fontWeight: 'bold', color: showAqiColor ? getAQIColor(airQualityData.pm25) : '#333' }}>
                          {airQualityData.pm25?.toFixed(1) || '—'} µg/m³
                        </span>
                      </div>
                      <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '8px' }}>
                        <span>PM10</span>
                        <span>{airQualityData.pm10?.toFixed(1) || '—'} µg/m³</span>
                      </div>
                      <div style={{
                        marginTop: '8px',
                        padding: '4px 8px',
                        borderRadius: '4px',
                        backgroundColor: getAQIColor(airQualityData.pm25),
                        color: airQualityData.pm25 <= 35.4 ? '#333' : 'white',
                        textAlign: 'center',
                        fontWeight: 'bold',
                        fontSize: '12px'
                      }}>
                        {getAirQualityLevel(airQualityData.pm25)}
                      </div>
                    </div>
                  ) : (
                    <div style={{ marginBottom: '15px', textAlign: 'center', padding: '10px' }}>
                      👆 <br />
                    </div>
                  )}
                </>

              )}

              {selectedPoint && (
                <button
                  onClick={() => fetchTickForecast(selectedPoint.coordinates[1], selectedPoint.coordinates[0])}
                  style={{
                    padding: '6px 12px',
                    background: '#af774c',
                    color: 'white',
                    border: 'none',
                    borderRadius: '6px',
                    cursor: 'pointer',
                    fontSize: '12px',
                    marginTop: '8px',
                    width: '100%'
                  }}
                >
                  Прогноз активности клещей🕷️
                </button>
              )}
              {showTickForecast && tickForecast.length > 0 && (
                <div style={{
                  marginTop: '15px',
                  paddingTop: '15px',
                  borderTop: '1px solid #e0e0e0'
                }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '12px' }}>
                    <h4 style={{ margin: 0, fontSize: '14px' }}>🕷️ Прогноз активности клещей</h4>
                    <button
                      onClick={() => setShowTickForecast(false)}
                      style={{ background: 'none', border: 'none', fontSize: '16px', cursor: 'pointer' }}
                    >
                      ✕
                    </button>
                  </div>

                  {/* Мини-календарь */}
                  <div style={{ display: 'flex', gap: '8px', overflowX: 'auto', paddingBottom: '10px', marginBottom: '15px' }}>
                    {tickForecast.map((day, idx) => (
                      <div
                        key={idx}
                        onClick={() => setSelectedDateIndex(idx)}
                        style={{
                          minWidth: '60px',
                          padding: '8px',
                          textAlign: 'center',
                          background: selectedDateIndex === idx ? '#af774c' : '#f5f5f5',
                          color: selectedDateIndex === idx ? 'white' : '#333',
                          borderRadius: '8px',
                          cursor: 'pointer'
                        }}
                      >
                        <div style={{ fontSize: '12px', fontWeight: 'bold' }}>{day.day_name?.slice(0, 3)}</div>
                        <div style={{ fontSize: '11px' }}>{day.date?.slice(5)}</div>
                        <div style={{ fontSize: '14px', fontWeight: 'bold' }}>{day.max_risk}%</div>
                      </div>
                    ))}
                  </div>

                  {/* Ползунок по часам */}
                  <div style={{ marginBottom: '15px' }}>
                    <label style={{ fontSize: '12px', color: '#666' }}>Часы: {selectedHour}:00</label>
                    <input
                      type="range"
                      min="8"
                      max="21"
                      value={selectedHour}
                      onChange={(e) => setSelectedHour(parseInt(e.target.value))}
                      style={{ width: '100%', marginTop: '8px' }}
                    />
                  </div>

                  {/* Отображение риска */}
                  {loadingForecast ? (
                    <div style={{ textAlign: 'center', padding: '20px' }}>Загрузка...</div>
                  ) : (
                    (() => {
                      const selectedDay = tickForecast[selectedDateIndex];
                      const hourRisk = selectedDay?.risks?.find(r => r.hour === selectedHour);
                      const riskValue = hourRisk?.risk || 0;
                      const riskColor = riskValue < 30 ? '#4caf50' : riskValue < 60 ? '#ff9800' : '#f44336';

                      return (
                        <div>
                          <div style={{ background: riskColor, borderRadius: '8px', padding: '12px', textAlign: 'center', color: 'white' }}>
                            <div style={{ fontSize: '28px', fontWeight: 'bold' }}>{riskValue}%</div>
                            <div style={{ fontSize: '12px' }}>риск активности клещей</div>
                          </div>
                          <div style={{ marginTop: '10px', fontSize: '12px', textAlign: 'center' }}>
                            {riskValue < 30 && '✅ Низкий риск'}
                            {riskValue >= 30 && riskValue < 60 && '⚠️ Умеренный риск'}
                            {riskValue >= 60 && '🚨 Высокий риск - будьте осторожны!'}
                          </div>
                        </div>
                      );
                    })()
                  )}
                </div>
              )}

              {showWind && windData && (
                <div>
                  <h3 style={{ margin: '0 0 10px 0', fontSize: '16px' }}>Ветер</h3>
                  <div style={{ display: 'flex', alignItems: 'center', gap: '15px' }}>
                    <div style={{
                      width: '50px',
                      height: '50px',
                      display: 'flex',
                      alignItems: 'center',
                      justifyContent: 'center',
                      transform: `rotate(${windData.direction}deg)`,
                      transition: 'transform 0.3s',
                      background: '#f5f5f5',
                      borderRadius: '50%'
                    }}>
                      <svg width="30" height="30" viewBox="0 0 24 24" fill="none">
                        <path d="M12 4 L12 20 M12 4 L8 8 M12 4 L16 8" stroke="#4facfe" strokeWidth="2" strokeLinecap="round" />
                      </svg>
                    </div>
                    <div>
                      <div style={{ fontWeight: 'bold', fontSize: '18px' }}>{getWindDirection(windData.direction)}</div>
                      <div style={{ fontSize: '14px', color: '#666' }}>{Math.round(windData.direction)}°</div>
                      <div style={{ fontSize: '12px', color: '#666' }}>{windData.speed?.toFixed(1)} км/ч</div>
                    </div>
                  </div>
                </div>
              )}
            </>
          )}


        </div>
      )}

      {/* Легенда качества воздуха */}
      <div style={{
        position: 'absolute',
        bottom: '20px',
        right: '20px',
        background: 'white',
        borderRadius: '8px',
        padding: '10px',
        boxShadow: '0 2px 8px rgba(0,0,0,0.1)',
        zIndex: 1000,
        fontSize: '12px'
      }}>
        <div style={{ fontWeight: 'bold', marginBottom: '8px' }}>📊 Качество воздуха (PM2.5)</div>
        <div style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '5px' }}>
          <div style={{ width: '12px', height: '12px', background: '#00db00', borderRadius: '2px' }}></div>
          <span>Хорошо (0-12)</span>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '5px' }}>
          <div style={{ width: '12px', height: '12px', background: '#e8e800', borderRadius: '2px' }}></div>
          <span>Удовлетворительно (12-35)</span>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '5px' }}>
          <div style={{ width: '12px', height: '12px', background: '#da6d00', borderRadius: '2px' }}></div>
          <span>Умеренно (35-55)</span>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
          <div style={{ width: '12px', height: '12px', background: '#d90000', borderRadius: '2px' }}></div>
          <span>Неблагоприятно (55+)</span>
        </div>
      </div>

      <div style={{
        position: 'absolute',
        top: '20px',
        left: '20px',
        background: 'rgba(255, 255, 255, 0.95)',
        backdropFilter: 'blur(4px)',
        borderRadius: '12px',
        padding: '12px 16px',
        boxShadow: '0 2px 12px rgba(0,0,0,0.15)',
        zIndex: 1000,
        fontFamily: 'system-ui, sans-serif',
        fontSize: '13px',
        minWidth: '180px'
      }}>
        <div style={{ fontWeight: 600, marginBottom: '10px', borderBottom: '1px solid #e0e0e0', paddingBottom: '6px' }}>
          Настройки карты
        </div>
        <label style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '8px', cursor: 'pointer' }}>
          <input
            type="checkbox"
            checked={showAirQualityLevel}
            onChange={(e) => setShowAirQualityLevel(e.target.checked)}
          />
          <span>📊 Уровень качества воздуха</span>
        </label>
        <label style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '8px', cursor: 'pointer' }}>
          <input
            type="checkbox"
            checked={showAqiColor}
            onChange={(e) => setShowAqiColor(e.target.checked)}
          />
          <span>🎨 Цветовая индикация AQI</span>
        </label>
        <label style={{ display: 'flex', alignItems: 'center', gap: '8px', cursor: 'pointer' }}>
          <input
            type="checkbox"
            checked={showWind}
            onChange={(e) => setShowWind(e.target.checked)}
          />
          <span>💨 Направление ветра</span>
        </label>
        {/* После чекбоксов, но до закрывающего div панели настроек */}
        <div style={{ marginTop: '12px', paddingTop: '8px', borderTop: '1px solid #e0e0e0' }}>
          <div style={{ fontSize: '12px', marginBottom: '8px', color: '#666' }}>
            🔍 Масштаб карты: {mapScale}%
          </div>
          <input
            type="range"
            min="50"
            max="150"
            value={mapScale}
            onChange={(e) => setMapScale(Number(e.target.value))}
            style={{ width: '100%', cursor: 'pointer' }}
          />
          <div style={{ display: 'flex', justifyContent: 'space-between', marginTop: '4px', fontSize: '10px', color: '#999' }}>
            <span>Меньше</span>
            <span>Стандарт</span>
            <span>Больше</span>
          </div>
        </div>
      </div>

      {/* Кнопка добавления нового инцидента */}
      <button
        onClick={() => router.visit('/incidents/create')}
        style={{
          position: 'absolute',
          bottom: '20px',
          left: '50%',
          transform: 'translateX(-50%)',
          padding: '12px 24px',
          background: '#bd893a 100%',
          color: 'white',
          border: 'none',
          borderRadius: '50px',
          cursor: 'pointer',
          fontSize: '14px',
          fontWeight: 'bold',
          boxShadow: '0 2px 10px rgba(0,0,0,0.2)',
          zIndex: 1000,
          transition: 'transform 0.2s',
        }}
        onMouseEnter={(e) => e.target.style.transform = 'translateX(-50%) scale(1.05)'}
        onMouseLeave={(e) => e.target.style.transform = 'translateX(-50%) scale(1)'}
      >
        ➕ Добавить инцидент
      </button>
    </div>
  );
}
