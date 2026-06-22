import React, { useCallback, useEffect, useRef, useState } from 'react';
import maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import { router, usePage } from '@inertiajs/react';
import RiskLegend from '../Components/RiskLegend';
import Layout from '../Components/Layout/Layout';
import styles from './IncidentIndexMapPage.module.css';
import {
  boundsFeatureCollection,
  clientPointToLngLat,
  clientRectToBounds,
  filterParksGeoJson,
  isBoundsLargeEnough,
} from '../utils/parksMapFilters';

const RISK_FILL_COLOR = [
  'step',
  ['get', 'risk_score'],
  '#80ff00',
  0.2, '#FED976',
  0.5, '#FD8D3C',
  0.8, '#800026',
];

export default function IncidentIndexMapPage({
  incidents,
  districts_geojson = null,
  parks_geojson = null,
  can_moderate = false,
}) {
  const { auth } = usePage().props;
  const canManageIncidents = Boolean(auth?.user?.is_medical_staff || auth?.user?.is_admin);
  const mapContainer = useRef(null);
  const map = useRef(null);
  const selectionBoxRef = useRef(null);
  const markersRef = useRef([]);
  const parksPopupRef = useRef(null);
  const parksGeoJsonRef = useRef(null);
  const isDrawingSelectionRef = useRef(false);
  const selectionStartRef = useRef(null);
  const selectionEndRef = useRef(null);
  const [airQualityData, setAirQualityData] = useState(null);
  const [windData, setWindData] = useState(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const [selectedPoint, setSelectedPoint] = useState(null);
  const [selectedDistrict, setSelectedDistrict] = useState(null);
  const [districtSummary, setDistrictSummary] = useState(null);
  const [districtSummaryLoading, setDistrictSummaryLoading] = useState(false);
  const [showAirQualityInPopup, setShowAirQualityInPopup] = useState(true);
  const [showWind, setShowWind] = useState(true);
  const [showRiskLayer, setShowRiskLayer] = useState(true);
  const [showParksLayer, setShowParksLayer] = useState(true);
  const [largeParksOnly, setLargeParksOnly] = useState(true);
  const [areaSelectionMode, setAreaSelectionMode] = useState(false);
  const [selectionBounds, setSelectionBounds] = useState(null);
  const [visibleParksCount, setVisibleParksCount] = useState(0);
  const [mapReady, setMapReady] = useState(false);
  const [showTickForecast, setShowTickForecast] = useState(false);
  const [tickForecast, setTickForecast] = useState([]);
  const [selectedHour, setSelectedHour] = useState(12);
  const [selectedDateIndex, setSelectedDateIndex] = useState(0);
  const [loadingForecast, setLoadingForecast] = useState(false);

  const largeGeodataMin = parks_geojson?.metadata?.large_geodata_min ?? 2000;
  const totalParksCount = parks_geojson?.features?.length ?? 0;

  const updateSelectionOverlay = useCallback((bounds) => {
    if (!map.current?.getSource('parks-selection')) {
      return;
    }

    map.current.getSource('parks-selection').setData(boundsFeatureCollection(bounds));
  }, []);

  const hideSelectionPreview = useCallback(() => {
    const box = selectionBoxRef.current;
    if (!box) {
      return;
    }

    box.style.display = 'none';
    box.style.width = '0';
    box.style.height = '0';
  }, []);

  const updateSelectionPreview = useCallback((clientX, clientY, startX, startY) => {
    const box = selectionBoxRef.current;
    const container = mapContainer.current;
    if (!box || !container) {
      return;
    }

    const rect = container.getBoundingClientRect();
    const left = Math.min(startX, clientX) - rect.left;
    const top = Math.min(startY, clientY) - rect.top;
    const width = Math.abs(clientX - startX);
    const height = Math.abs(clientY - startY);

    box.style.display = 'block';
    box.style.left = `${left}px`;
    box.style.top = `${top}px`;
    box.style.width = `${width}px`;
    box.style.height = `${height}px`;
  }, []);

  const applyParksFilter = useCallback((boundsOverride = selectionBounds) => {
    const sourceGeoJson = parksGeoJsonRef.current;
    if (!sourceGeoJson || !map.current?.getSource('parks-risk')) {
      return;
    }

    const filtered = filterParksGeoJson(sourceGeoJson, {
      largeOnly: largeParksOnly,
      minGeodataLength: largeGeodataMin,
      bounds: boundsOverride,
    });

    map.current.getSource('parks-risk').setData(filtered);
    setVisibleParksCount(filtered.features?.length ?? 0);
  }, [largeGeodataMin, largeParksOnly, selectionBounds]);

  const clearSelectionBounds = useCallback(() => {
    setSelectionBounds(null);
    hideSelectionPreview();
    updateSelectionOverlay(null);
    applyParksFilter(null);
  }, [applyParksFilter, hideSelectionPreview, updateSelectionOverlay]);

  const startAreaSelection = () => {
    parksPopupRef.current?.remove();
    setAreaSelectionMode(true);
  };

  const cancelAreaSelection = () => {
    isDrawingSelectionRef.current = false;
    selectionStartRef.current = null;
    selectionEndRef.current = null;
    hideSelectionPreview();
    updateSelectionOverlay(selectionBounds);
    setAreaSelectionMode(false);
  };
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
    setError(null);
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
    try {
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), 20000);

      const response = await fetch(
        `/api/v1/map/point-weather?lat=${lat}&lon=${lon}`,
        { signal: controller.signal, headers: { Accept: 'application/json' } }
      );

      clearTimeout(timeoutId);

      if (!response.ok) {
        throw new Error('API error');
      }

      const data = await response.json();

      if (data.air_quality) {
        setAirQualityData({
          pm25: data.air_quality.pm25,
          pm10: data.air_quality.pm10,
          latitude: lat,
          longitude: lon,
        });
      } else {
        setAirQualityData(null);
      }

      setShowTickForecast(false);
      setTickForecast([]);

      if (data.wind) {
        setWindData({
          direction: data.wind.direction,
          speed: data.wind.speed,
        });
      } else {
        setWindData(null);
      }
    } catch (error) {
      console.error('Ошибка загрузки данных:', error);
      setError('Не удалось загрузить данные. Попробуйте ещё раз.');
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
      const response = await fetch(`/api/v1/weather/tick-forecast/${lat}/${lon}`);
      const data = await response.json();
      if (data.success) {
        setTickForecast(data.data);
        setSelectedDateIndex(0);
        setSelectedHour(new Date().getHours());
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
      if (isDrawingSelectionRef.current) {
        return;
      }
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
      addRiskLayers(districts_geojson);
      parksGeoJsonRef.current = parks_geojson;
      addParksLayer(parks_geojson);
      addSelectionLayer();
      setVisibleParksCount(parks_geojson?.features?.length ?? 0);
      setMapReady(true);
      map.current.resize();

      if (!incidents || incidents.length === 0) return;

      incidents.forEach(incident => {
        if (!incident.location?.coordinates) return;

        const isPending = incident.moderation_status === 'pending';
        const markerColor = isPending ? '#ff9800' : '#ff4444';

        // Создаем маркер без предварительного popup
        const marker = new maplibregl.Marker({ color: markerColor })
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
                ${isPending ? '<span style="display:inline-block;margin-bottom:4px;padding:2px 8px;background:#fff3e0;color:#e65100;border-radius:4px;font-size:11px;">На модерации</span>' : ''}
                ${incident.creator?.name ? `<small style="color: #888; display: block;">👤 ${incident.creator.name}</small>` : ''}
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
                  style="flex: 1; padding: 6px 12px; background: #ff4444; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: 500; transition: transform 0.2s; ${canManageIncidents ? '' : 'display:none;'}"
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

    const resizeMap = () => map.current?.resize();
    window.addEventListener('resize', resizeMap);
    const resizeObserver = mapContainer.current
      ? new ResizeObserver(resizeMap)
      : null;
    resizeObserver?.observe(mapContainer.current);

    return () => {
      window.removeEventListener('resize', resizeMap);
      resizeObserver?.disconnect();
      markersRef.current.forEach((marker) => marker.remove());
      markersRef.current = [];
      if (map.current) {
        map.current.remove();
        map.current = null;
      }
      setMapReady(false);
    };
  }, [incidents, canManageIncidents, districts_geojson, parks_geojson]);

  useEffect(() => {
    if (!map.current) return;
    const visibility = showRiskLayer ? 'visible' : 'none';
    ['districts-risk-fill', 'districts-risk-border'].forEach((layerId) => {
      if (map.current.getLayer(layerId)) {
        map.current.setLayoutProperty(layerId, 'visibility', visibility);
      }
    });
    if (!showRiskLayer) {
      setSelectedDistrict(null);
      setDistrictSummary(null);
    }
  }, [showRiskLayer]);

  useEffect(() => {
    if (!map.current) {
      return;
    }

    const parksVisible = showParksLayer ? 'visible' : 'none';
    if (map.current.getLayer('parks-risk-circles')) {
      map.current.setLayoutProperty('parks-risk-circles', 'visibility', parksVisible);
    }

    const selectionVisible = (areaSelectionMode || selectionBounds) ? 'visible' : parksVisible;
    if (map.current.getLayer('parks-selection-fill')) {
      map.current.setLayoutProperty('parks-selection-fill', 'visibility', selectionVisible);
    }
    if (map.current.getLayer('parks-selection-border')) {
      map.current.setLayoutProperty('parks-selection-border', 'visibility', selectionVisible);
    }
  }, [showParksLayer, areaSelectionMode, selectionBounds]);

  useEffect(() => {
    if (!mapReady || !map.current?.getSource('parks-risk')) {
      return;
    }
    applyParksFilter();
  }, [applyParksFilter, mapReady]);

  useEffect(() => {
    if (!mapReady || !map.current || !areaSelectionMode) {
      isDrawingSelectionRef.current = false;
      selectionStartRef.current = null;
      selectionEndRef.current = null;
      return undefined;
    }

    const canvas = map.current.getCanvas();
    const dragRotate = map.current.dragRotate;
    const boxZoom = map.current.boxZoom;

    dragRotate?.disable();
    boxZoom?.disable();

    let startClientX = 0;
    let startClientY = 0;

    const finishDrawing = (clientX, clientY) => {
      if (!isDrawingSelectionRef.current) {
        return;
      }

      const bounds = clientRectToBounds(map.current, canvas, startClientX, startClientY, clientX, clientY);
      isDrawingSelectionRef.current = false;
      selectionStartRef.current = null;
      selectionEndRef.current = null;
      hideSelectionPreview();

      if (isBoundsLargeEnough(bounds)) {
        setSelectionBounds(bounds);
        updateSelectionOverlay(bounds);
        setAreaSelectionMode(false);
      } else {
        updateSelectionOverlay(selectionBounds);
      }
    };

    const onContextMenu = (event) => {
      event.preventDefault();
    };

    const onMouseDown = (event) => {
      if (event.button !== 2) {
        return;
      }

      event.preventDefault();
      event.stopPropagation();

      isDrawingSelectionRef.current = true;
      startClientX = event.clientX;
      startClientY = event.clientY;
      selectionStartRef.current = clientPointToLngLat(map.current, canvas, event.clientX, event.clientY);
      selectionEndRef.current = selectionStartRef.current;
      updateSelectionPreview(event.clientX, event.clientY, startClientX, startClientY);
    };

    const onMouseMove = (event) => {
      if (!isDrawingSelectionRef.current) {
        return;
      }

      selectionEndRef.current = clientPointToLngLat(map.current, canvas, event.clientX, event.clientY);
      updateSelectionPreview(event.clientX, event.clientY, startClientX, startClientY);
    };

    const onMouseUp = (event) => {
      if (event.button !== 2 || !isDrawingSelectionRef.current) {
        return;
      }

      event.preventDefault();
      finishDrawing(event.clientX, event.clientY);
    };

    canvas.addEventListener('contextmenu', onContextMenu);
    canvas.addEventListener('mousedown', onMouseDown, true);
    window.addEventListener('mousemove', onMouseMove);
    window.addEventListener('mouseup', onMouseUp);

    return () => {
      canvas.removeEventListener('contextmenu', onContextMenu);
      canvas.removeEventListener('mousedown', onMouseDown, true);
      window.removeEventListener('mousemove', onMouseMove);
      window.removeEventListener('mouseup', onMouseUp);
      dragRotate?.enable();
      boxZoom?.enable();
      hideSelectionPreview();
      isDrawingSelectionRef.current = false;
      selectionStartRef.current = null;
      selectionEndRef.current = null;
    };
  }, [
    areaSelectionMode,
    hideSelectionPreview,
    mapReady,
    selectionBounds,
    updateSelectionOverlay,
    updateSelectionPreview,
  ]);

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
    if (pm25 <= 12) return 'Хорошо';
    if (pm25 <= 35.4) return 'Удовлетворительно';
    if (pm25 <= 55.4) return 'Умеренно';
    return 'Неблагоприятно';
  };

  const getDistrictRiskLabel = (score) => {
    if (score >= 0.8) return 'Критический';
    if (score >= 0.5) return 'Высокий';
    if (score >= 0.2) return 'Умеренный';
    return 'Низкий';
  };

  const closeDistrictPanel = () => {
    setSelectedDistrict(null);
    setDistrictSummary(null);
  };

  useEffect(() => {
    if (!selectedDistrict?.id) {
      setDistrictSummary(null);
      return undefined;
    }

    let cancelled = false;
    setDistrictSummaryLoading(true);

    fetch(`/api/v1/districts/${selectedDistrict.id}/summary`, { headers: { Accept: 'application/json' } })
      .then((response) => (response.ok ? response.json() : null))
      .then((data) => {
        if (!cancelled) setDistrictSummary(data);
      })
      .catch((err) => console.error('district summary failed', err))
      .finally(() => {
        if (!cancelled) setDistrictSummaryLoading(false);
      });

    return () => { cancelled = true; };
  }, [selectedDistrict?.id]);

  const addRiskLayers = (geoJson) => {
    if (!map.current || !geoJson?.features?.length) return;
    if (map.current.getSource('districts-risk')) return;

    map.current.addSource('districts-risk', {
      type: 'geojson',
      data: geoJson,
    });

    map.current.addLayer({
      id: 'districts-risk-fill',
      type: 'fill',
      source: 'districts-risk',
      paint: {
        'fill-color': RISK_FILL_COLOR,
        'fill-opacity': 0.45,
        'fill-outline-color': '#ffffff',
      },
    });

    map.current.addLayer({
      id: 'districts-risk-border',
      type: 'line',
      source: 'districts-risk',
      paint: {
        'line-color': '#ffffff',
        'line-width': 1,
      },
    });

    map.current.on('click', 'districts-risk-fill', (e) => {
      e.originalEvent?.stopPropagation();
      const props = e.features?.[0]?.properties;
      if (!props) return;

      const districtId = props.district_id;
      setSelectedDistrict({
        id: districtId,
        name: props.name,
        risk: props.risk_score || 0,
        is_endemic: props.is_endemic || false,
        temperature: props.temperature,
        humidity: props.humidity,
      });
    });

    map.current.on('mouseenter', 'districts-risk-fill', () => {
      map.current.getCanvas().style.cursor = 'pointer';
    });

    map.current.on('mouseleave', 'districts-risk-fill', () => {
      map.current.getCanvas().style.cursor = 'crosshair';
    });
  };

  const addSelectionLayer = () => {
    if (!map.current || map.current.getSource('parks-selection')) {
      return;
    }

    map.current.addSource('parks-selection', {
      type: 'geojson',
      data: boundsFeatureCollection(null),
    });

    map.current.addLayer({
      id: 'parks-selection-fill',
      type: 'fill',
      source: 'parks-selection',
      paint: {
        'fill-color': '#2196f3',
        'fill-opacity': 0.12,
      },
    });

    map.current.addLayer({
      id: 'parks-selection-border',
      type: 'line',
      source: 'parks-selection',
      paint: {
        'line-color': '#1565c0',
        'line-width': 2,
        'line-dasharray': [2, 2],
      },
    });
  };

  const addParksLayer = (geoJson) => {
    if (!map.current || !geoJson?.features?.length) return;
    if (map.current.getSource('parks-risk')) return;

    map.current.addSource('parks-risk', {
      type: 'geojson',
      data: geoJson,
    });

    map.current.addLayer({
      id: 'parks-risk-circles',
      type: 'circle',
      source: 'parks-risk',
      paint: {
        'circle-radius': [
          'case',
          ['get', 'is_high_risk'],
          11,
          8,
        ],
        'circle-color': RISK_FILL_COLOR,
        'circle-opacity': 0.9,
        'circle-stroke-width': 2,
        'circle-stroke-color': '#ffffff',
      },
    });

    map.current.on('click', 'parks-risk-circles', (e) => {
      e.originalEvent?.stopPropagation();
      const feature = e.features?.[0];
      const props = feature?.properties;
      if (!props) return;

      parksPopupRef.current?.remove();
      parksPopupRef.current = new maplibregl.Popup({ offset: 12, closeButton: true })
        .setLngLat(e.lngLat)
        .setHTML(`
          <div style="font-family: system-ui, sans-serif; min-width: 200px;">
            <strong style="font-size: 14px;">🌳 ${props.park || 'Парк'}</strong>
            <div style="font-size: 12px; color: #666; margin-top: 6px;">Район: ${props.district || '—'}</div>
            <div style="font-size: 13px; margin-top: 8px;">
              Риск (природа): <strong>${((props.risk_score || 0) * 100).toFixed(1)}%</strong>
            </div>
            ${props.is_endemic ? '<div style="font-size: 11px; color: #e65100; margin-top: 4px;">⚠️ Эндемичный район</div>' : ''}
            <div style="font-size: 11px; color: #888; margin-top: 6px;">
              T: ${props.temperature ?? '—'}°C · H: ${props.humidity ?? '—'}%
            </div>
          </div>
        `)
        .addTo(map.current);
    });

    map.current.on('mouseenter', 'parks-risk-circles', () => {
      map.current.getCanvas().style.cursor = 'pointer';
    });

    map.current.on('mouseleave', 'parks-risk-circles', () => {
      map.current.getCanvas().style.cursor = 'crosshair';
    });
  };

  return (
    <div className={styles.pageRoot}>
      <div className={styles.mainColumn}>
        <div className={styles.mapHint}>
          <strong>Как пользоваться картой:</strong>{' '}
          кликните по карте или маркеру инцидента — справа откроется панель с качеством воздуха и ветром;
          клик по району — сводка риска слева. Масштаб — колёсиком мыши или кнопками +/−.
          Для парков — фильтр «крупные» в настройках; выделение области — кнопка в левом нижнем углу карты (ПКМ).
          Слои и панель настраиваются ниже.
        </div>

        <div className={styles.mapArea}>
          <div ref={mapContainer} className={styles.mapCanvas} />
          <div ref={selectionBoxRef} className={styles.selectionBox} aria-hidden="true" />

          {showParksLayer && (
            <div className={styles.mapAreaControls}>
              {areaSelectionMode && (
                <div className={styles.mapAreaControlsHint}>
                  <span>
                    ПКМ — выделить область · ЛКМ — двигать карту
                  </span>
                  <button type="button" className={styles.mapAreaControlsHintBtn} onClick={cancelAreaSelection}>
                    Отмена
                  </button>
                </div>
              )}

              <div className={styles.mapAreaControlsRow}>
                <button
                  type="button"
                  className={styles.parksFilterBtn}
                  onClick={startAreaSelection}
                  disabled={areaSelectionMode || !mapReady}
                >
                  {selectionBounds ? 'Изменить область' : 'Выделить область'}
                </button>
                {selectionBounds && (
                  <button
                    type="button"
                    className={styles.parksFilterBtnSecondary}
                    onClick={clearSelectionBounds}
                  >
                    Сбросить область
                  </button>
                )}
              </div>

              {totalParksCount > 0 && (
                <div className={styles.parksCountHint}>
                  Показано: {visibleParksCount} из {totalParksCount}
                  {largeParksOnly ? ' · крупные' : ''}
                  {selectionBounds ? ' · в области' : ''}
                </div>
              )}
            </div>
          )}

      {/* Инфопанель качества воздуха */}
      {(airQualityData || windData || loading || error || selectedPoint) && (
        <div className={styles.infoPanel}>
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
          ) : error ? (
            <div style={{ textAlign: 'center', padding: '20px', color: '#c0392b' }}>
              <div>⚠️ {error}</div>
            </div>
          ) : (
            <>
              {showAirQualityInPopup && (
                <>
                  <h3 style={{ margin: '0 0 10px 0', fontSize: '16px' }}>Качество воздуха</h3>
                  {airQualityData ? (
                    <div style={{ marginBottom: '15px' }}>
                      <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '8px' }}>
                        <span>PM2.5</span>
                        <span style={{ fontWeight: 'bold', color: getAQIColor(airQualityData.pm25) }}>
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

                  {/* Ползунок по часам (0–23) */}
                  <div style={{ marginBottom: '15px' }}>
                    <label style={{ fontSize: '12px', color: '#666' }}>
                      Час: {String(selectedHour).padStart(2, '0')}:00
                    </label>
                    <input
                      type="range"
                      min="0"
                      max="23"
                      step="1"
                      value={selectedHour}
                      onChange={(e) => setSelectedHour(parseInt(e.target.value, 10))}
                      style={{ width: '100%', marginTop: '8px' }}
                    />
                    <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: '10px', color: '#999', marginTop: '4px' }}>
                      <span>00:00</span>
                      <span>12:00</span>
                      <span>23:00</span>
                    </div>
                  </div>

                  {/* Отображение риска */}
                  {loadingForecast ? (
                    <div style={{ textAlign: 'center', padding: '20px' }}>Загрузка...</div>
                  ) : (
                    (() => {
                      const selectedDay = tickForecast[selectedDateIndex];
                      const hourRisk = selectedDay?.risks?.[selectedHour]
                        ?? selectedDay?.risks?.find((r) => r.hour === selectedHour);
                      const riskValue = hourRisk?.risk ?? 0;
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

      {/* Панель выбранного района */}
      {selectedDistrict && (
          <div className={styles.districtPanel}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'start', gap: '12px' }}>
              <div style={{ flex: 1 }}>
                <div style={{ fontWeight: 700, fontSize: '16px' }}>{selectedDistrict.name}</div>
                {districtSummaryLoading ? (
                  <div style={{ fontSize: '13px', color: '#888', marginTop: '8px' }}>Загрузка…</div>
                ) : districtSummary ? (
                  <>
                    <div style={{ fontSize: '14px', marginTop: '8px' }}>
                      Риск сегодня:{' '}
                      <strong>{districtSummary.risk_percent}%</strong>
                      {' '}({districtSummary.risk_level_label || getDistrictRiskLabel(selectedDistrict.risk)})
                    </div>
                    {districtSummary.temperature != null && (
                      <div style={{ fontSize: '12px', color: '#666', marginTop: '4px' }}>
                        T: {districtSummary.temperature}°C · H: {districtSummary.humidity ?? '—'}%
                      </div>
                    )}
                    {districtSummary.is_endemic ? (
                      <div style={{ marginTop: '10px', padding: '8px', background: '#fff3e0', borderRadius: '8px', fontSize: '12px' }}>
                        <div style={{ color: '#e65100', fontWeight: 600 }}>⚠️ Эндемичный район</div>
                        {districtSummary.endemic_disease_labels?.length > 0 ? (
                          <ul style={{ margin: '6px 0 0', paddingLeft: '18px' }}>
                            {districtSummary.endemic_disease_labels.map((label) => (
                              <li key={label}>{label}</li>
                            ))}
                          </ul>
                        ) : (
                          <div style={{ marginTop: '4px', color: '#666' }}>Болезни не указаны</div>
                        )}
                      </div>
                    ) : (
                      <div style={{ fontSize: '12px', color: '#666', marginTop: '8px' }}>Не эндемичный район</div>
                    )}
                    {districtSummary.nearest_park && (
                      <div style={{ marginTop: '10px', fontSize: '13px', paddingTop: '10px', borderTop: '1px solid #eee' }}>
                        <div style={{ fontWeight: 600 }}>🌳 Ближайший парк</div>
                        <div>{districtSummary.nearest_park.name}</div>
                        <div style={{ fontSize: '12px', color: '#666' }}>
                          ~{districtSummary.nearest_park.distance_km} км от центра района
                        </div>
                      </div>
                    )}
                  </>
                ) : (
                  <div style={{ fontSize: '13px', color: '#666', marginTop: '8px' }}>
                    Риск: <strong>{(selectedDistrict.risk * 100).toFixed(1)}%</strong>
                    {' '}({getDistrictRiskLabel(selectedDistrict.risk)})
                  </div>
                )}
              </div>
              <button
                type="button"
                onClick={closeDistrictPanel}
                style={{ background: 'none', border: 'none', fontSize: '20px', cursor: 'pointer', lineHeight: 1 }}
                aria-label="Закрыть"
              >
                ✕
              </button>
            </div>
          </div>
      )}

      {canManageIncidents && (
      <button
        type="button"
        onClick={() => router.visit('/incidents/create')}
        className={styles.addBtn}
      >
        ➕ Добавить инцидент
      </button>
      )}
        </div>

        <div className={styles.bottomBar}>
          <aside className={styles.settingsPanel}>
            <div className={styles.settingsTitle}>Настройки карты</div>
            <div className={styles.settingsColumns}>
              <div className={styles.settingsCol}>
                <label className={styles.settingLabel}>
                  <input type="checkbox" checked={showRiskLayer} onChange={(e) => setShowRiskLayer(e.target.checked)} />
                  <span>🗺️ Риски по районам</span>
                </label>
                <label className={styles.settingLabel}>
                  <input type="checkbox" checked={showParksLayer} onChange={(e) => setShowParksLayer(e.target.checked)} />
                  <span>🌳 Парки с риском</span>
                </label>
              </div>
              <div className={styles.settingsCol}>
                <label className={styles.settingLabel}>
                  <input
                    type="checkbox"
                    checked={showAirQualityInPopup}
                    onChange={(e) => setShowAirQualityInPopup(e.target.checked)}
                  />
                  <span>📊 Качество воздуха</span>
                </label>
                <label className={styles.settingLabel}>
                  <input type="checkbox" checked={showWind} onChange={(e) => setShowWind(e.target.checked)} />
                  <span>💨 Ветер</span>
                </label>
                <label className={styles.settingLabel}>
                  <input
                    type="checkbox"
                    checked={largeParksOnly}
                    onChange={(e) => setLargeParksOnly(e.target.checked)}
                    disabled={!showParksLayer}
                  />
                  <span>🏞️ Только крупные парки</span>
                </label>
              </div>
            </div>
          </aside>

          <div className={styles.legendsBar}>
            <div className={styles.legendBlock}>
              <RiskLegend />
            </div>
            <div className={`${styles.legendBlock} ${styles.aqiLegend}`}>
              <div className={styles.aqiLegendTitle}>📊 Качество воздуха (PM2.5)</div>
              <div className={styles.aqiLegendRow}>
                <div className={styles.aqiSwatchGood} />
                <span>Хорошо (0–12)</span>
              </div>
              <div className={styles.aqiLegendRow}>
                <div className={styles.aqiSwatchFair} />
                <span>Удовлетворительно (12–35)</span>
              </div>
              <div className={styles.aqiLegendRow}>
                <div className={styles.aqiSwatchModerate} />
                <span>Умеренно (35–55)</span>
              </div>
              <div className={styles.aqiLegendRow}>
                <div className={styles.aqiSwatchPoor} />
                <span>Неблагоприятно (55+)</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

IncidentIndexMapPage.layout = (page) => (
  <Layout mainVariant="fullBleed">{page}</Layout>
);
