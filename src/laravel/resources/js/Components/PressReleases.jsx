import React, { useState } from 'react';

export default function PressReleases({ releases = [] }) {
  const [expanded, setExpanded] = useState(false);
  const visibleCount = expanded ? releases.length : 3;

  if (releases.length === 0) {
    return (
      <div style={{
        padding: '12px 16px',
        background: '#f5f5f5',
        borderRadius: '8px',
        color: '#666',
        fontSize: '14px',
        textAlign: 'center',
      }}>
        Нет активных предупреждений
      </div>
    );
  }

  const getIcon = (type) => {
    switch (type) {
      case 'critical': return '🚨';
      case 'high_risk': return '⚠️';
      case 'anomaly': return '📈';
      case 'endemic': return '🧬';
      default: return 'ℹ️';
    }
  };

  const getColor = (type) => {
    switch (type) {
      case 'critical': return '#d32f2f';
      case 'high_risk': return '#f57c00';
      case 'anomaly': return '#e65100';
      case 'endemic': return '#7b1fa2';
      default: return '#1976d2';
    }
  };

  return (
    <div style={{
      padding: '12px 16px',
      background: 'rgba(255,255,255,0.95)',
      borderRadius: '12px',
      boxShadow: '0 2px 10px rgba(0,0,0,0.1)',
      maxHeight: expanded ? '500px' : '300px',
      overflowY: 'auto',
      transition: 'max-height 0.3s ease',
    }}>
      <div style={{ 
        display: 'flex', 
        justifyContent: 'space-between', 
        alignItems: 'center',
        marginBottom: '12px',
        borderBottom: '1px solid #eee',
        paddingBottom: '8px',
      }}>
        <h4 style={{ margin: 0, fontSize: '16px' }}>
          📰 Пресс-релизы
          <span style={{ 
            marginLeft: '8px', 
            fontSize: '12px', 
            color: '#666',
            fontWeight: 'normal',
          }}>
            ({releases.length})
          </span>
        </h4>
        {releases.length > 3 && (
          <button
            onClick={() => setExpanded(!expanded)}
            style={{
              background: 'none',
              border: 'none',
              color: '#1976d2',
              cursor: 'pointer',
              fontSize: '13px',
            }}
          >
            {expanded ? 'Скрыть' : 'Показать все'}
          </button>
        )}
      </div>

      {releases.slice(0, visibleCount).map((release) => (
        <div
          key={release.id}
          style={{
            display: 'flex',
            gap: '12px',
            padding: '10px 12px',
            marginBottom: '6px',
            background: '#f8f9fa',
            borderRadius: '6px',
            borderLeft: `4px solid ${getColor(release.trigger_type)}`,
          }}
        >
          <div style={{ fontSize: '20px' }}>
            {getIcon(release.trigger_type)}
          </div>
          <div style={{ flex: 1 }}>
            <div style={{ 
              display: 'flex', 
              justifyContent: 'space-between',
              alignItems: 'start',
            }}>
              <span style={{ fontWeight: 'bold', fontSize: '14px' }}>
                {release.district_name}
              </span>
              <span style={{ fontSize: '11px', color: '#999' }}>
                {release.published_at}
              </span>
            </div>
            <div style={{ fontSize: '13px', marginTop: '4px', color: '#444' }}>
              {release.message.length > 150 && !expanded 
                ? release.message.substring(0, 150) + '...' 
                : release.message}
            </div>
            <div style={{ 
              marginTop: '6px', 
              fontSize: '12px',
              display: 'flex',
              gap: '12px',
              color: '#666',
            }}>
              <span>Риск: {(release.risk_score * 100).toFixed(1)}%</span>
              {release.delta && (
                <span style={{ color: release.delta > 0 ? '#f44336' : '#4caf50' }}>
                  {release.delta > 0 ? '↑' : '↓'} {Math.abs(release.delta * 100).toFixed(1)}%
                </span>
              )}
            </div>
          </div>
        </div>
      ))}
    </div>
  );
}