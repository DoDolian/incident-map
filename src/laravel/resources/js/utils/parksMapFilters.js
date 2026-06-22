export function normalizeBounds(pointA, pointB) {
  return {
    west: Math.min(pointA.lng, pointB.lng),
    east: Math.max(pointA.lng, pointB.lng),
    south: Math.min(pointA.lat, pointB.lat),
    north: Math.max(pointA.lat, pointB.lat),
  };
}

export function pointInBounds(lon, lat, bounds) {
  return (
    lon >= bounds.west
    && lon <= bounds.east
    && lat >= bounds.south
    && lat <= bounds.north
  );
}

export function filterParksGeoJson(geoJson, { largeOnly = false, minGeodataLength = 2000, bounds = null } = {}) {
  if (!geoJson?.features) {
    return geoJson;
  }

  let features = geoJson.features;

  if (largeOnly) {
    features = features.filter((feature) => {
      const props = feature.properties || {};
      if (props.is_forced_small) {
        return false;
      }

      return props.is_large || props.is_primary || (props.geodata_length ?? 0) >= minGeodataLength;
    });
  }

  if (bounds) {
    features = features.filter((feature) => {
      const [lon, lat] = feature.geometry?.coordinates ?? [];
      if (lon == null || lat == null) {
        return false;
      }
      return pointInBounds(lon, lat, bounds);
    });
  }

  return {
    ...geoJson,
    features,
  };
}

export function boundsToFeature(bounds) {
  if (!bounds) {
    return null;
  }

  const { west, south, east, north } = bounds;

  return {
    type: 'Feature',
    geometry: {
      type: 'Polygon',
      coordinates: [[
        [west, south],
        [east, south],
        [east, north],
        [west, north],
        [west, south],
      ]],
    },
    properties: {},
  };
}

export function boundsFeatureCollection(bounds) {
  const feature = boundsToFeature(bounds);
  if (!feature) {
    return { type: 'FeatureCollection', features: [] };
  }

  return { type: 'FeatureCollection', features: [feature] };
}

export function isBoundsLargeEnough(bounds, minSideDegrees = 0.00025) {
  if (!bounds) {
    return false;
  }

  const width = bounds.east - bounds.west;
  const height = bounds.north - bounds.south;

  return width >= minSideDegrees && height >= minSideDegrees;
}

export function clientPointToLngLat(map, canvas, clientX, clientY) {
  const rect = canvas.getBoundingClientRect();
  const x = (clientX - rect.left) * (canvas.width / rect.width);
  const y = (clientY - rect.top) * (canvas.height / rect.height);
  const lngLat = map.unproject([x, y]);

  return { lng: lngLat.lng, lat: lngLat.lat };
}

export function clientRectToBounds(map, canvas, x1, y1, x2, y2) {
  const pointA = clientPointToLngLat(map, canvas, x1, y1);
  const pointB = clientPointToLngLat(map, canvas, x2, y2);

  return normalizeBounds(pointA, pointB);
}
