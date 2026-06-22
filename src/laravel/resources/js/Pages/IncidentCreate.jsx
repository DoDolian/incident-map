import React, { useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import MapPicker from '../Components/MapPicker';

const today = new Date().toISOString().slice(0, 10);

export default function IncidentCreate() {
  const { errors: pageErrors } = usePage().props;
  const [addressLoading, setAddressLoading] = useState(false);

  const { data, setData, post, processing, errors } = useForm({
    occured_date: today,
    occured_hour: new Date().getHours(),
    infection: '',
    address: '',
    anamnesis: '',
    location: [37.6173, 55.7558],
  });

  const formErrors = { ...pageErrors, ...errors };

  const handleSubmit = (e) => {
    e.preventDefault();
    post('/incidents');
  };

  const fetchAddress = async (lat, lon) => {
    setAddressLoading(true);
    try {
      const response = await fetch(`/api/v1/map/reverse-geocode?lat=${lat}&lon=${lon}`, {
        headers: { Accept: 'application/json' },
      });
      if (response.ok) {
        const payload = await response.json();
        if (payload.address) {
          setData('address', payload.address);
        }
      }
    } catch (err) {
      console.error('reverse-geocode failed', err);
    } finally {
      setAddressLoading(false);
    }
  };

  const handleMapClick = (lng, lat) => {
    setData('location', [lng, lat]);
    fetchAddress(lat, lng);
  };

  const fieldStyle = { width: '100%', padding: '8px', boxSizing: 'border-box' };
  const labelStyle = { display: 'block', marginBottom: '4px', fontWeight: 500 };
  const groupStyle = { marginBottom: '15px' };

  return (
    <div style={{ maxWidth: '640px', margin: '0 auto', padding: 'clamp(12px, 3vw, 20px)' }}>
      <h1 style={{ fontSize: 'clamp(1.25rem, 4vw, 1.75rem)' }}>Сообщение об укусе</h1>
      <p style={{ color: '#666', fontSize: '14px', marginBottom: '20px' }}>
        Поля со звёздочкой обязательны. Данные отправляются на модерацию (кроме администратора).
      </p>

      <form onSubmit={handleSubmit}>
        <div style={groupStyle}>
          <label htmlFor="occured_date" style={labelStyle}>Дата укуса *</label>
          <input
            type="date"
            id="occured_date"
            value={data.occured_date}
            max={today}
            onChange={(e) => setData('occured_date', e.target.value)}
            required
            style={fieldStyle}
          />
          <small style={{ color: '#888' }}>Или введите вручную в формате ГГГГ-ММ-ДД</small>
          {formErrors.occured_date && <div style={{ color: 'red', fontSize: '13px' }}>{formErrors.occured_date}</div>}
        </div>

        <div style={groupStyle}>
          <label htmlFor="occured_hour" style={labelStyle}>Час укуса (0–23) *</label>
          <select
            id="occured_hour"
            value={data.occured_hour}
            onChange={(e) => setData('occured_hour', parseInt(e.target.value, 10))}
            required
            style={fieldStyle}
          >
            {Array.from({ length: 24 }, (_, hour) => (
              <option key={hour} value={hour}>
                {String(hour).padStart(2, '0')}:00
              </option>
            ))}
          </select>
          {formErrors.occured_hour && <div style={{ color: 'red', fontSize: '13px' }}>{formErrors.occured_hour}</div>}
        </div>

        <div style={groupStyle}>
          <label htmlFor="infection" style={labelStyle}>Заражение *</label>
          <select
            id="infection"
            value={data.infection}
            onChange={(e) => setData('infection', e.target.value)}
            required
            style={fieldStyle}
          >
            <option value="" disabled>Выберите…</option>
            <option value="none">Нет</option>
            <option value="encephalitis">{'\u042D\u043D\u0446\u0435\u0444\u0430\u043B\u0438\u0442'}</option>
            <option value="borreliosis">Боррелиоз</option>
          </select>
          {formErrors.infection && <div style={{ color: 'red', fontSize: '13px' }}>{formErrors.infection}</div>}
        </div>

        <div style={groupStyle}>
          <label htmlFor="address" style={labelStyle}>
            Адрес {addressLoading && <span style={{ fontWeight: 400, color: '#888' }}>(определяется…)</span>}
          </label>
          <input
            type="text"
            id="address"
            value={data.address}
            onChange={(e) => setData('address', e.target.value)}
            placeholder="Подставится при клике на карте"
            style={fieldStyle}
          />
          {formErrors.address && <div style={{ color: 'red', fontSize: '13px' }}>{formErrors.address}</div>}
        </div>

        <div style={groupStyle}>
          <label htmlFor="anamnesis" style={labelStyle}>
            Описание <span style={{ fontWeight: 400, color: '#888' }}>(до 400 символов)</span>
          </label>
          <textarea
            id="anamnesis"
            value={data.anamnesis}
            onChange={(e) => setData('anamnesis', e.target.value.slice(0, 400))}
            rows="4"
            maxLength={400}
            style={fieldStyle}
          />
          <div style={{ fontSize: '12px', color: '#999', textAlign: 'right' }}>
            {data.anamnesis.length}/400
          </div>
          {formErrors.anamnesis && <div style={{ color: 'red', fontSize: '13px' }}>{formErrors.anamnesis}</div>}
        </div>

        <div style={groupStyle}>
          <label style={labelStyle}>Место на карте *</label>
          <MapPicker
            initialCenter={data.location}
            onMapClick={handleMapClick}
            height="min(400px, 50vh)"
          />
          <div style={{ fontSize: '12px', marginTop: '5px', color: '#666' }}>
            Кликните на карте — координаты и адрес обновятся автоматически.
            {' '}
            {data.location[1]?.toFixed(5)}, {data.location[0]?.toFixed(5)}
          </div>
          {formErrors.location && <div style={{ color: 'red', fontSize: '13px' }}>{formErrors.location}</div>}
        </div>

        <button
          type="submit"
          disabled={processing}
          style={{
            padding: '10px 20px',
            background: '#bd893a',
            color: 'white',
            border: 'none',
            borderRadius: '5px',
            cursor: processing ? 'wait' : 'pointer',
            width: '100%',
            maxWidth: '320px',
          }}
        >
          {processing ? 'Отправка…' : 'Отправить сообщение'}
        </button>
      </form>
    </div>
  );
}
