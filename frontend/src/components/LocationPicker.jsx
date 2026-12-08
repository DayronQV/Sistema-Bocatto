import { useEffect, useMemo, useRef, useState } from "react";
import {
  MapContainer,
  Marker,
  TileLayer,
  useMap,
  useMapEvents,
} from "react-leaflet";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import markerIcon2x from "leaflet/dist/images/marker-icon-2x.png";
import markerIcon from "leaflet/dist/images/marker-icon.png";
import markerShadow from "leaflet/dist/images/marker-shadow.png";
import Icon from "./Icon";

// Usamos un ícono explícito: el ícono por defecto de Leaflet antepone su propio
// imagePath a estas URLs y, en pantallas retina, rompe la imagen del marcador.
const markerIconInstance = L.icon({
  iconRetinaUrl: markerIcon2x,
  iconUrl: markerIcon,
  shadowUrl: markerShadow,
  iconSize: [25, 41],
  iconAnchor: [12, 41],
  popupAnchor: [1, -34],
  tooltipAnchor: [16, -28],
  shadowSize: [41, 41],
});

const DEFAULT_CENTER = [-2.1709, -79.9224]; // Guayaquil, centro aproximado del negocio.
const TILE_URL = "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png";
const TILE_ATTR =
  '&copy; colaboradores de <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
const round = (value) => Math.round(value * 1e6) / 1e6;

// Leaflet necesita recalcular su tamaño cuando el mapa se monta dentro de un panel.
function FixSize() {
  const map = useMap();
  useEffect(() => {
    const timer = setTimeout(() => map.invalidateSize(), 0);
    return () => clearTimeout(timer);
  }, [map]);
  return null;
}

function Recenter({ center, zoom }) {
  const map = useMap();
  useEffect(() => {
    if (center) map.flyTo(center, zoom ?? map.getZoom(), { duration: 0.8 });
  }, [center && center[0], center && center[1]]); // eslint-disable-line react-hooks/exhaustive-deps
  return null;
}

function ClickToPlace({ onPick }) {
  useMapEvents({
    click(event) {
      onPick(event.latlng.lat, event.latlng.lng);
    },
  });
  return null;
}

function DraggableMarker({ position, onMove }) {
  const ref = useRef(null);
  const handlers = useMemo(
    () => ({
      dragend() {
        const marker = ref.current;
        if (marker) {
          const point = marker.getLatLng();
          onMove(point.lat, point.lng);
        }
      },
    }),
    [onMove],
  );
  return (
    <Marker
      draggable
      icon={markerIconInstance}
      eventHandlers={handlers}
      position={position}
      ref={ref}
    />
  );
}

export default function LocationPicker({ value, onChange, readOnly = false }) {
  const hasValue =
    value && value.lat != null && value.lng != null && !Number.isNaN(value.lat);
  const position = hasValue ? [value.lat, value.lng] : null;
  const [status, setStatus] = useState("");
  const [flyTo, setFlyTo] = useState(position);

  function place(lat, lng) {
    onChange(round(lat), round(lng));
  }

  function locate() {
    if (!("geolocation" in navigator)) {
      setStatus("unavailable");
      return;
    }
    setStatus("locating");
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        const lat = round(pos.coords.latitude);
        const lng = round(pos.coords.longitude);
        onChange(lat, lng);
        setFlyTo([lat, lng]);
        setStatus("located");
      },
      (err) =>
        setStatus(
          err.code === err.PERMISSION_DENIED ? "denied" : "unavailable",
        ),
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 },
    );
  }

  if (readOnly) {
    if (!hasValue) return null;
    return (
      <div className="location-view">
        <div className="location-map">
          <MapContainer
            center={position}
            zoom={16}
            scrollWheelZoom={false}
            className="location-map-canvas"
          >
            <TileLayer attribution={TILE_ATTR} url={TILE_URL} />
            <Marker icon={markerIconInstance} position={position} />
            <FixSize />
          </MapContainer>
        </div>
        <a
          className="location-osm-link"
          href={`https://www.openstreetmap.org/?mlat=${value.lat}&mlon=${value.lng}#map=17/${value.lat}/${value.lng}`}
          target="_blank"
          rel="noreferrer"
        >
          <Icon name="pin" size={16} />
          Abrir en OpenStreetMap
        </a>
      </div>
    );
  }

  return (
    <div className="location-picker">
      <div className="location-picker-head">
        <button
          type="button"
          className="button button-ghost location-btn"
          onClick={locate}
          disabled={status === "locating"}
        >
          <Icon name="pin" size={20} />
          {status === "locating"
            ? "Obteniendo ubicación…"
            : "Usar mi ubicación actual"}
        </button>
        {hasValue && (
          <span className="location-coords">
            <Icon name="check" size={16} />
            Ubicación fijada
          </span>
        )}
      </div>
      <div className="location-map">
        <MapContainer
          center={position || DEFAULT_CENTER}
          zoom={position ? 16 : 13}
          scrollWheelZoom
          className="location-map-canvas"
        >
          <TileLayer attribution={TILE_ATTR} url={TILE_URL} />
          <ClickToPlace onPick={place} />
          {position && <DraggableMarker position={position} onMove={place} />}
          <Recenter center={flyTo} zoom={16} />
          <FixSize />
        </MapContainer>
      </div>
      <p className="location-hint" role="status">
        {status === "denied" &&
          "No pudimos acceder a tu ubicación. Toca el mapa para marcar tu domicilio."}
        {status === "unavailable" &&
          "Tu navegador no entregó la ubicación. Toca el mapa para marcar tu domicilio."}
        {status !== "denied" &&
          status !== "unavailable" &&
          (hasValue
            ? "Arrastra el marcador o toca el mapa para ajustar tu ubicación exacta."
            : "Opcional: usa tu ubicación actual o toca el mapa para marcar tu domicilio.")}
      </p>
      {hasValue && (
        <button
          type="button"
          className="location-clear"
          onClick={() => onChange(null, null)}
        >
          Quitar ubicación
        </button>
      )}
    </div>
  );
}
