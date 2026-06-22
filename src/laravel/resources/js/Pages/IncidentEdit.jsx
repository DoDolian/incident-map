import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import MapPicker from '../Components/MapPicker';

export default function IncidentEdit({ incident }) {
  const coordinates = incident.location?.coordinates ?? [37.6173, 55.7558];

  const { data, setData, put, processing, errors } = useForm({
    title: incident.title ?? '',
    anamnesis: incident.anamnesis ?? '',
    address: incident.address ?? '',
    occured_on: incident.occured_on
      ? new Date(incident.occured_on).toISOString().slice(0, 16)
      : new Date().toISOString().slice(0, 16),
    location: coordinates,
  });

  const handleSubmit = (e) => {
    e.preventDefault();
    put(`/incidents/${incident.id}`);
  };

  return (
    <>
      <Head title={`Редактирование: ${incident.title}`} />
      <div style={{ maxWidth: '600px', margin: '0 auto', padding: '20px' }}>
        <h1>Редактирование инцидента</h1>
        <form onSubmit={handleSubmit}>
          <div style={{ marginBottom: '15px' }}>
            <label htmlFor="title">Заголовок *</label>
            <input
              type="text"
              id="title"
              value={data.title}
              onChange={(e) => setData('title', e.target.value)}
              required
              style={{ width: '100%', padding: '8px' }}
            />
            {errors.title && <div style={{ color: 'red' }}>{errors.title}</div>}
          </div>

          <div style={{ marginBottom: '15px' }}>
            <label htmlFor="anamnesis">Описание *</label>
            <textarea
              id="anamnesis"
              value={data.anamnesis}
              onChange={(e) => setData('anamnesis', e.target.value)}
              required
              rows="3"
              style={{ width: '100%', padding: '8px' }}
            />
            {errors.anamnesis && <div style={{ color: 'red' }}>{errors.anamnesis}</div>}
          </div>

          <div style={{ marginBottom: '15px' }}>
            <label htmlFor="occured_on">Дата и время *</label>
            <input
              type="datetime-local"
              id="occured_on"
              value={data.occured_on}
              onChange={(e) => setData('occured_on', e.target.value)}
              required
              style={{ width: '100%', padding: '8px' }}
            />
            {errors.occured_on && <div style={{ color: 'red' }}>{errors.occured_on}</div>}
          </div>

          <div style={{ marginBottom: '15px' }}>
            <label htmlFor="address">Адрес</label>
            <input
              type="text"
              id="address"
              value={data.address}
              onChange={(e) => setData('address', e.target.value)}
              style={{ width: '100%', padding: '8px' }}
            />
          </div>

          <div style={{ marginBottom: '15px' }}>
            <label>Местоположение на карте</label>
            <MapPicker
              initialCenter={data.location}
              onMapClick={(lng, lat) => setData('location', [lng, lat])}
              height="400px"
            />
          </div>

          <div style={{ display: 'flex', gap: '12px' }}>
            <button type="submit" disabled={processing} style={{ padding: '10px 20px', background: '#4facfe', color: 'white', border: 'none', borderRadius: '5px' }}>
              {processing ? 'Сохранение...' : 'Сохранить'}
            </button>
            <Link href="/incidents" style={{ alignSelf: 'center' }}>Отмена</Link>
          </div>
        </form>
      </div>
    </>
  );
}
