// import React, { useEffect, useRef } from 'react';
// import maplibregl from 'maplibre-gl';
// import 'maplibre-gl/dist/maplibre-gl.css';

// export default function MapPopup() {
//   const mapContainer = useRef(null);
//   const map = useRef(null);

//   useEffect(() => {
//     if (map.current) return;

//     map.current = new maplibregl.Map({
//       container: mapContainer.current,
//       style: {
//         version: 8,
//         sources: {
//           'osm': {
//             type: 'raster',
//             tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
//             tileSize: 256,
//             attribution: '© OpenStreetMap contributors'
//           }
//         },
//         layers: [{
//           id: 'osm',
//           type: 'raster',
//           source: 'osm'
//         }]
//       },
//       center: [37.6173, 55.7558],
//       zoom: 10
//     });

//     map.current.addControl(new maplibregl.NavigationControl());

//     return () => map.current?.remove();
//   }, []);

//   return (
//     <div style={{ width: '100%', height: '100vh', margin: 0, padding: 0 }}>
//       <div ref={mapContainer} style={{ width: '100%', height: '100%' }} />
//     </div>
//   );
// }