import React, { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import RiskChoroplethMap from '../Components/RiskChoroplethMap';
import RiskLegend from '../Components/RiskLegend';

export default function RiskMap({
  districts_risks = [],
  districts_geojson = null,
  incidents = [],
  statistics = null,
  today = null,
}) {
  const { auth } = usePage().props;
  const canManageIncidents = Boolean(auth?.user?.is_medical_staff || auth?.user?.is_admin);

  const [showDistricts, setShowDistricts] = useState(true);
  const [showIncidents, setShowIncidents] = useState(true);
  const [showLegend, setShowLegend] = useState(true);
  const [showStats, setShowStats] = useState(true);

  return (
    <>
      <Head title="Карта рисков" />

      <div style={{ position: 'relative', width: '100%', height: 'calc(100vh - 80px)' }}>
        {districts_geojson ? (
          <RiskChoroplethMap
            geoJson={districts_geojson}
            risks={districts_risks}
            incidents={incidents}
            showDistricts={showDistricts}
            showIncidents={showIncidents}
            canManageIncidents={canManageIncidents}
            height="100%"
          />
        ) : (
          <div style={{
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            height: '100%',
            color: '#666',
          }}>
            GeoJSON районов не найден
          </div>
        )}

        {/* Панель слоёв */}
        <div style={{
          position: 'absolute',
          top: '20px',
          left: '20px',
          zIndex: 1000,
          background: 'rgba(255,255,255,0.95)',
          borderRadius: '12px',
          padding: '12px 16px',
          boxShadow: '0 2px 12px rgba(0,0,0,0.15)',
          fontFamily: 'system-ui, sans-serif',
          fontSize: '13px',
          minWidth: '200px',
        }}>
          <div style={{ fontWeight: 600, marginBottom: '10px', borderBottom: '1px solid #e0e0e0', paddingBottom: '6px' }}>
            Слои карты
          </div>
          <label style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '8px', cursor: 'pointer' }}>
            <input
              type="checkbox"
              checked={showDistricts}
              onChange={(e) => setShowDistricts(e.target.checked)}
            />
            <span>🗺️ Риски по районам</span>
          </label>
          <label style={{ display: 'flex', alignItems: 'center', gap: '8px', cursor: 'pointer' }}>
            <input
              type="checkbox"
              checked={showIncidents}
              onChange={(e) => setShowIncidents(e.target.checked)}
            />
            <span>📍 Инциденты ({incidents.length})</span>
          </label>
          {canManageIncidents && (
            <Link
              href="/incidents/create"
              style={{
                display: 'block',
                marginTop: '12px',
                padding: '8px 12px',
                background: '#bd893a',
                color: 'white',
                borderRadius: '8px',
                textAlign: 'center',
                textDecoration: 'none',
                fontWeight: 600,
                fontSize: '12px',
              }}
            >
              ➕ Добавить инцидент
            </Link>
          )}
        </div>

        {showLegend && (
          <div style={{
            position: 'absolute',
            bottom: '30px',
            left: '20px',
            zIndex: 1000,
          }}>
            <RiskLegend />
          </div>
        )}

        {statistics && showStats && (
          <div style={{
            position: 'absolute',
            bottom: '30px',
            right: '20px',
            zIndex: 1000,
            background: 'rgba(255,255,255,0.95)',
            padding: '12px 16px',
            borderRadius: '8px',
            boxShadow: '0 2px 10px rgba(0,0,0,0.2)',
            fontSize: '13px',
            fontFamily: 'system-ui, sans-serif',
            minWidth: '180px',
          }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '8px' }}>
              <span style={{ fontWeight: 'bold' }}>📊 Статистика</span>
              <button
                onClick={() => setShowStats(false)}
                style={{ background: 'none', border: 'none', cursor: 'pointer', fontSize: '16px' }}
              >
                ✕
              </button>
            </div>
            <div style={{ display: 'flex', justifyContent: 'space-between' }}>
              <span>Районов:</span>
              <span>{statistics.total_districts}</span>
            </div>
            <div style={{ display: 'flex', justifyContent: 'space-between' }}>
              <span>Средний риск:</span>
              <span>{(statistics.avg_risk * 100).toFixed(1)}%</span>
            </div>
            <div style={{ display: 'flex', justifyContent: 'space-between' }}>
              <span>Инцидентов:</span>
              <span>{incidents.length}</span>
            </div>
            {statistics.high_risk_count > 0 && (
              <div style={{ color: '#f44336', fontWeight: 'bold', marginTop: '4px' }}>
                ⚠️ {statistics.high_risk_count} с высоким риском
              </div>
            )}
            <div style={{ marginTop: '4px', fontSize: '11px', color: '#999', textAlign: 'center' }}>
              На {today || 'сегодня'}
            </div>
          </div>
        )}

        {!showStats && statistics && (
          <button
            onClick={() => setShowStats(true)}
            style={{
              position: 'absolute',
              bottom: '30px',
              right: '20px',
              zIndex: 1000,
              padding: '8px 12px',
              background: 'rgba(255,255,255,0.95)',
              border: '1px solid #ddd',
              borderRadius: '6px',
              cursor: 'pointer',
              fontSize: '13px',
            }}
          >
            📊 Статистика
          </button>
        )}
      </div>
    </>
  );
}
