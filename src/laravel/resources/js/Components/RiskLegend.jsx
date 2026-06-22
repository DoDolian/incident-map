import React from 'react';

export default function RiskLegend({ showTitle = true }) {
  const levels = [
    { label: 'Критический', color: '#800026', range: '> 80%' },
    { label: 'Высокий', color: '#FD8D3C', range: '50-80%' },
    { label: 'Умеренный', color: '#FED976', range: '20-50%' },
    { label: 'Низкий', color: '#80ff00', range: '0-20%' },
  ];

  return (
    <div style={{
      display: 'flex',
      flexDirection: 'column',
      gap: '4px',
      padding: '8px 12px',
      background: 'var(--card-bg, rgba(255,255,255,0.95))',
      color: 'var(--text-primary, #1a1a1a)',
      borderRadius: '8px',
      boxShadow: '0 2px 8px var(--shadow-color, rgba(0,0,0,0.15))',
      fontSize: '12px',
      fontFamily: 'system-ui, sans-serif',
    }}>
      {showTitle && <div style={{ fontWeight: 'bold', marginBottom: '4px' }}>Уровень риска</div>}
      {levels.map((level) => (
        <div key={level.label} style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
          <div style={{ width: '16px', height: '16px', background: level.color, borderRadius: '3px' }} />
          <span style={{ flex: 1 }}>{level.label}</span>
          <span style={{ color: 'var(--text-secondary, #666)', fontSize: '11px' }}>{level.range}</span>
        </div>
      ))}
    </div>
  );
}