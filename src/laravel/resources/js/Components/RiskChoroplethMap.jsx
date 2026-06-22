import React, { useEffect, useRef, useState } from 'react';
import maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import { router } from '@inertiajs/react';

const RISK_FILL_COLOR = [
  'step',
  ['get', 'risk_score'],
  '#80ff00',
  0.2, '#FED976',
  0.5, '#FD8D3C',
  0.8, '#800026',
];

export default function RiskChoroplethMap({
  geoJson,
  risks,
  incidents = [],
  showDistricts = true,
  showIncidents = true,
  canManageIncidents = false,
  height = '100vh',
}) {
  const mapContainer = useRef(null);
  const map = useRef(null);
  const markersRef = useRef([]);
  const [mapReady, setMapReady] = useState(false);
  const [selectedDistrict, setSelectedDistrict] = useState(null);

  const getColor = (riskScore) => {
    if (riskScore >= 0.8) return '#800026';
    if (riskScore >= 0.5) return '#FD8D3C';
    if (riskScore >= 0.2) return '#FED976';
    return '#80ff00';
  };

  const getRiskLevel = (riskScore) => {
    if (riskScore >= 0.8) return 'Критический';
    if (riskScore >= 0.5) return 'Высокий';
    if (riskScore >= 0.2) return 'Умеренный';
    return 'Низкий';
  };

  const mergeRiskData = (data) => {
    if (!data?.features || !risks) return data;

    return {
      ...data,
      features: data.features.map((feature) => {
        const districtName = feature.properties?.name;
        const risk = risks.find((r) => r.district_name === districtName);

        if (!risk) return feature;

        return {
          ...feature,
          properties: {
            ...feature.properties,
            risk_score: risk.risk_score || 0,
            risk_level: risk.risk_level || 'low',
            is_endemic: risk.is_endemic || false,
            temperature: risk.temperature,
            humidity: risk.humidity,
            delta: risk.delta,
          },
        };
      }),
    };
  };

  const deleteIncident = async (incidentId, event) => {
    if (event) event.stopPropagation();
    if (!confirm('Вы уверены, что хотите удалить инцидент?')) return;

    try {
      const response = await fetch(`/incidents/${incidentId}`, {
        method: 'DELETE',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
      });

      if (response.ok) {
        router.visit('/incidents', { preserveScroll: true });
      }
    } catch (error) {
      console.error('Ошибка удаления:', error);
    }
  };

  const attachIncidentMarker = (incident) => {
    if (!map.current || !incident.location?.coordinates) return;

    const lat = incident.location.coordinates[1];
    const lon = incident.location.coordinates[0];

    const marker = new maplibregl.Marker({ color: '#e53935' })
      .setLngLat([lon, lat])
      .addTo(map.current);

    marker.getElement().addEventListener('click', (e) => {
      e.stopPropagation();
      e.preventDefault();

      const popupContent = `
        <div style="font-family: system-ui, sans-serif; min-width: 200px;">
          <strong style="font-size: 14px; display: block; margin-bottom: 4px;">
            ${incident.title || incident.anamnesis || 'Инцидент'}
          </strong>
          ${incident.anamnesis ? `<p style="margin: 0 0 6px; font-size: 13px; color: #444;">${incident.anamnesis}</p>` : ''}
          ${incident.address ? `<small style="color: #666; display: block;">📍 ${incident.address}</small>` : ''}
          <small style="color: #999; display: block; margin-top: 4px;">
            🕒 ${new Date(incident.created_at).toLocaleString('ru-RU')}
          </small>
          ${canManageIncidents ? `
            <button
              id="delete-incident-btn-${incident.id}"
              style="margin-top: 10px; width: 100%; padding: 6px; background: #e53935; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 12px;"
            >
              🗑️ Удалить
            </button>
          ` : ''}
        </div>
      `;

      const popup = new maplibregl.Popup({ offset: 25, maxWidth: '280px' }).setHTML(popupContent);
      marker.setPopup(popup).togglePopup();

      if (canManageIncidents) {
        setTimeout(() => {
          const deleteBtn = document.getElementById(`delete-incident-btn-${incident.id}`);
          deleteBtn?.addEventListener('click', (btnEvent) => {
            btnEvent.stopPropagation();
            deleteIncident(incident.id, btnEvent);
          });
        }, 100);
      }
    });

    markersRef.current.push(marker);
  };

  useEffect(() => {
    if (!geoJson?.features?.length || map.current) return;

    map.current = new maplibregl.Map({
      container: mapContainer.current,
      style: {
        version: 8,
        sources: {
          osm: {
            type: 'raster',
            tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
            tileSize: 256,
            attribution: '© OpenStreetMap contributors',
          },
        },
        layers: [{
          id: 'osm',
          type: 'raster',
          source: 'osm',
        }],
      },
      center: [37.6173, 55.7558],
      zoom: 10,
    });

    map.current.addControl(new maplibregl.NavigationControl(), 'top-right');

    map.current.on('load', () => {
      map.current.addSource('districts', {
        type: 'geojson',
        data: mergeRiskData(geoJson),
      });

      map.current.addLayer({
        id: 'districts-fill',
        type: 'fill',
        source: 'districts',
        paint: {
          'fill-color': RISK_FILL_COLOR,
          'fill-opacity': 0.7,
          'fill-outline-color': '#ffffff',
        },
      });

      map.current.addLayer({
        id: 'districts-border',
        type: 'line',
        source: 'districts',
        paint: {
          'line-color': '#ffffff',
          'line-width': 1.5,
        },
      });

      setMapReady(true);
    });

    map.current.on('click', 'districts-fill', (e) => {
      const properties = e.features[0]?.properties;
      if (!properties) return;

      const districtData = risks?.find((r) => r.district_name === properties.name);
      setSelectedDistrict({
        name: properties.name,
        risk: properties.risk_score || 0,
        is_endemic: properties.is_endemic || false,
        ...districtData,
      });
    });

    map.current.on('mouseenter', 'districts-fill', () => {
      if (showDistricts) map.current.getCanvas().style.cursor = 'pointer';
    });

    map.current.on('mouseleave', 'districts-fill', () => {
      map.current.getCanvas().style.cursor = '';
    });

    return () => {
      markersRef.current.forEach((marker) => marker.remove());
      markersRef.current = [];
      if (map.current) {
        map.current.remove();
        map.current = null;
      }
      setMapReady(false);
    };
  }, [geoJson]);

  useEffect(() => {
    if (!map.current || !mapReady) return;

    const source = map.current.getSource('districts');
    if (source) {
      source.setData(mergeRiskData(geoJson));
    }
  }, [risks, geoJson, mapReady]);

  useEffect(() => {
    if (!map.current || !mapReady) return;

    if (map.current.getLayer('districts-fill')) {
      map.current.setLayoutProperty('districts-fill', 'visibility', showDistricts ? 'visible' : 'none');
    }
    if (map.current.getLayer('districts-border')) {
      map.current.setLayoutProperty('districts-border', 'visibility', showDistricts ? 'visible' : 'none');
    }
  }, [showDistricts, mapReady]);

  useEffect(() => {
    if (!map.current || !mapReady) return;

    markersRef.current.forEach((marker) => marker.remove());
    markersRef.current = [];

    if (!showIncidents || !incidents?.length) return;

    incidents.forEach((incident) => attachIncidentMarker(incident));
  }, [incidents, showIncidents, canManageIncidents, mapReady]);

  return (
    <div style={{ position: 'relative', width: '100%', height }}>
      <div ref={mapContainer} style={{ width: '100%', height: '100%' }} />

      {selectedDistrict && (
        <div style={{
          position: 'absolute',
          top: '20px',
          right: '20px',
          background: 'rgba(255,255,255,0.95)',
          padding: '16px 20px',
          borderRadius: '12px',
          boxShadow: '0 2px 15px rgba(0,0,0,0.2)',
          zIndex: 1000,
          maxWidth: '280px',
          fontFamily: 'system-ui, sans-serif',
        }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'start' }}>
            <h3 style={{ margin: 0, fontSize: '18px' }}>{selectedDistrict.name}</h3>
            <button
              onClick={() => setSelectedDistrict(null)}
              style={{ background: 'none', border: 'none', fontSize: '20px', cursor: 'pointer' }}
            >
              ✕
            </button>
          </div>
          <div style={{ marginTop: '8px' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
              <div style={{
                width: '16px',
                height: '16px',
                background: getColor(selectedDistrict.risk),
                borderRadius: '4px',
              }} />
              <span style={{ fontWeight: 'bold', fontSize: '20px' }}>
                {(selectedDistrict.risk * 100).toFixed(1)}%
              </span>
              <span style={{ color: '#666' }}>— {getRiskLevel(selectedDistrict.risk)}</span>
            </div>
            {selectedDistrict.is_endemic && (
              <div style={{
                marginTop: '8px',
                padding: '4px 12px',
                background: '#ffeb3b',
                borderRadius: '4px',
                fontSize: '12px',
                fontWeight: 'bold',
              }}>
                ⚠️ Эндемичный район
              </div>
            )}
            {selectedDistrict.temperature != null && (
              <div style={{ marginTop: '8px', fontSize: '13px', color: '#666' }}>
                🌡️ {selectedDistrict.temperature}°C • 💧 {selectedDistrict.humidity}%
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
