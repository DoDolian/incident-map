import React from 'react';
import { Head, Link } from '@inertiajs/react';

export default function IncidentShow({ incident }) {
  const coordinates = incident.location?.coordinates ?? [0, 0];

  return (
    <>
      <Head title={incident.title} />
      <div style={{ maxWidth: '640px', margin: '0 auto', padding: '20px' }}>
        <h1>{incident.title}</h1>
        <p style={{ color: '#666' }}>
          {new Date(incident.occured_on).toLocaleString('ru-RU')}
        </p>
        <p>{incident.anamnesis}</p>
        {incident.address && <p>📍 {incident.address}</p>}
        <p style={{ fontSize: '13px', color: '#888' }}>
          Координаты: {coordinates[1]?.toFixed?.(5)}, {coordinates[0]?.toFixed?.(5)}
        </p>
        <div style={{ display: 'flex', gap: '12px', marginTop: '20px' }}>
          <Link href="/incidents" style={{ color: '#4facfe' }}>← К карте</Link>
          <Link href={`/incidents/${incident.id}/edit`} style={{ color: '#4facfe' }}>Редактировать</Link>
        </div>
      </div>
    </>
  );
}
