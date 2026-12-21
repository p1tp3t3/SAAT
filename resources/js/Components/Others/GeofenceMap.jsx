import L from 'leaflet';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';
import Icon from '@/Components/Others/Icon';
import { DEFAULT_CENTER } from '@/utils/defaultLocation';
import Box from '@mui/material/Box';
import IconButton from '@mui/material/IconButton';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Circle, CircleMarker, MapContainer, Marker, Polyline, Popup, TileLayer, Tooltip as MapTooltip, useMap, useMapEvents } from 'react-leaflet';

// Bundlers break Leaflet's default icon paths; point them at the packaged images.
delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({ iconRetinaUrl: markerIcon2x, iconUrl: markerIcon, shadowUrl: markerShadow });

const circleStyle = { color: '#2563eb', fillColor: '#60a5fa', fillOpacity: 0.2, weight: 2 };
const tileUrl = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
const tileAttribution = '&copy; OpenStreetMap contributors';

/** Every map zooms with the mouse wheel, a pinch or a double click; past 19 (the closest OpenStreetMap has) its picture is enlarged. */
const zoomByHand = { scrollWheelZoom: true, touchZoom: true, doubleClickZoom: true, minZoom: 3, maxZoom: 21 };

/** Where new geofences start: the default location (Settings; until it is set, the campus). Its name: DEFAULT_CENTER.label. */
export { DEFAULT_CENTER };

/** Re-measures the map after it becomes visible (modals, hidden steps). */
function InvalidateOnShow() {
    const map = useMap();

    useEffect(() => {
        const timer = setTimeout(() => map.invalidateSize(), 100);
        return () => clearTimeout(timer);
    }, [map]);

    return null;
}

/** Pans the map when the center changes from outside (e.g. device location). */
function FollowCenter({ center }) {
    const map = useMap();

    useEffect(() => {
        map.setView([center.lat, center.lng], map.getZoom());
    }, [center.lat, center.lng, map]);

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

/* ---------------------------------------------------------------------------------------------
 * Land / water check.
 * OpenStreetMap tiles paint water in one colour (#aad3df). The tile under a point is loaded
 * (tiles allow cross-origin reads) and the pixels around the point are sampled: if most of them
 * are water, the point is on water. When the tile cannot be read the check is skipped ('unknown').
 * ------------------------------------------------------------------------------------------- */
const WATER_RGB = [170, 211, 223];
const CHECK_ZOOM = 17;
const tileCache = new Map();
const TILE_TIMEOUT_MS = 4000;

function loadTile(x, y, z) {
    const key = `${z}/${x}/${y}`;
    if (!tileCache.has(key)) {
        tileCache.set(
            key,
            new Promise((resolve, reject) => {
                const image = new Image();
                image.crossOrigin = 'anonymous';
                image.onload = () => resolve(image);
                image.onerror = reject;
                // A slow or blocked map server must not hold the form up: give up after a few seconds.
                setTimeout(() => reject(new Error('Map tile timed out')), TILE_TIMEOUT_MS);
                // Same tile servers (a/b/c) the visible map loads from.
                image.src = `https://${'abc'[Math.abs(x + y) % 3]}.tile.openstreetmap.org/${z}/${x}/${y}.png`;
            }).catch((error) => {
                tileCache.delete(key);
                throw error;
            }),
        );
    }

    return tileCache.get(key);
}

/** Resolves to 'land', 'water' or 'unknown'. */
export async function checkSurface(lat, lng) {
    try {
        const scale = 256 * 2 ** CHECK_ZOOM;
        const sin = Math.sin((lat * Math.PI) / 180);
        const px = ((lng + 180) / 360) * scale;
        const py = (0.5 - Math.log((1 + sin) / (1 - sin)) / (4 * Math.PI)) * scale;
        const tileX = Math.floor(px / 256);
        const tileY = Math.floor(py / 256);
        const image = await loadTile(tileX, tileY, CHECK_ZOOM);

        const canvas = document.createElement('canvas');
        canvas.width = 256;
        canvas.height = 256;
        const context = canvas.getContext('2d', { willReadFrequently: true });
        context.drawImage(image, 0, 0);

        const cx = Math.floor(px - tileX * 256);
        const cy = Math.floor(py - tileY * 256);
        const size = 7;
        const x0 = Math.min(Math.max(cx - 3, 0), 256 - size);
        const y0 = Math.min(Math.max(cy - 3, 0), 256 - size);
        const pixels = context.getImageData(x0, y0, size, size).data;

        let water = 0;
        for (let index = 0; index < pixels.length; index += 4) {
            const close = Math.abs(pixels[index] - WATER_RGB[0]) < 14 && Math.abs(pixels[index + 1] - WATER_RGB[1]) < 14 && Math.abs(pixels[index + 2] - WATER_RGB[2]) < 14;
            if (close) {
                water += 1;
            }
        }

        return water / (size * size) > 0.6 ? 'water' : 'land';
    } catch {
        return 'unknown';
    }
}

/* ------------------------------------------------------------------------------------------- */

const METERS_PER_DEGREE = 111320;
export const MIN_RADIUS = 10;
export const MAX_RADIUS = 5000;

/** Point `distance` metres from center in the direction `bearing` (radians, 0 = north). Fine for geofence-sized circles. */
function offsetPoint(center, distance, bearing) {
    return {
        lat: center.lat + (distance * Math.cos(bearing)) / METERS_PER_DEGREE,
        lng: center.lng + (distance * Math.sin(bearing)) / (METERS_PER_DEGREE * Math.cos((center.lat * Math.PI) / 180)),
    };
}

/** Share of the circle above which a geofence counts as "mostly water". */
const AREA_WATER_LIMIT = 0.5;

/**
 * Samples the geofence circle for water: the center, plus 8 points on the edge and 8 halfway out.
 * Resolves to { water, total, share, mostlyWater }; points whose tile can't be read count as land.
 */
export async function checkArea(center, radius) {
    const points = [center];
    for (let index = 0; index < 8; index += 1) {
        const bearing = (index * Math.PI) / 4;
        points.push(offsetPoint(center, radius, bearing), offsetPoint(center, radius / 2, bearing));
    }

    const surfaces = await Promise.all(points.map((point) => checkSurface(point.lat, point.lng)));
    const water = surfaces.filter((surface) => surface === 'water').length;
    const share = water / points.length;

    return { water, total: points.length, share, mostlyWater: share > AREA_WATER_LIMIT };
}

const resizeHandleIcon = L.divIcon({
    className: '',
    html: '<div style="width:18px;height:18px;border-radius:9999px;background:#fff;border:3px solid #2563eb;box-shadow:0 1px 4px rgba(0,0,0,.4);cursor:grab"></div>',
    iconSize: [18, 18],
    iconAnchor: [9, 9],
});

/** Drag handle on the circle's edge; dragging it sets the radius. */
function ResizeHandle({ center, radius, onResize, onResizeEnd }) {
    const bearing = useRef(Math.PI / 2); // start on the east edge
    const handleRef = useRef(null);
    const startRadius = useRef(radius);
    const lastRadius = useRef(radius);
    const position = offsetPoint(center, radius, bearing.current);

    const handlers = useMemo(
        () => ({
            dragstart() {
                startRadius.current = radius;
            },
            dragend() {
                onResizeEnd?.(lastRadius.current, startRadius.current);
            },
            drag() {
                const point = handleRef.current?.getLatLng();
                if (!point) {
                    return;
                }
                const dy = (point.lat - center.lat) * METERS_PER_DEGREE;
                const dx = (point.lng - center.lng) * METERS_PER_DEGREE * Math.cos((center.lat * Math.PI) / 180);
                bearing.current = Math.atan2(dx, dy);
                lastRadius.current = Math.round(Math.min(MAX_RADIUS, Math.max(MIN_RADIUS, Math.hypot(dx, dy))));
                onResize(lastRadius.current);
            },
        }),
        [center.lat, center.lng, onResize, onResizeEnd, radius],
    );

    return <Marker position={[position.lat, position.lng]} icon={resizeHandleIcon} draggable eventHandlers={handlers} ref={handleRef} title="Drag to resize the geofence" />;
}

/**
 * Buttons stacked in the map's top-right corner (Leaflet control styling).
 * Clicks and scrolls on them don't reach the map.
 */
function MapControls({ children }) {
    const ref = useRef(null);

    useEffect(() => {
        if (ref.current) {
            L.DomEvent.disableClickPropagation(ref.current);
            L.DomEvent.disableScrollPropagation(ref.current);
        }
    }, []);

    return (
        <div ref={ref} className="leaflet-top leaflet-right">
            {children}
        </div>
    );
}

function ControlButton({ title, icon, onClick, busy = false, active = false }) {
    return (
        <div className="leaflet-control leaflet-bar">
            <Tooltip title={title} placement="left">
                <span>
                    <IconButton
                        onClick={onClick}
                        disabled={busy}
                        aria-label={title}
                        aria-pressed={active || undefined}
                        size="small"
                        sx={{
                            width: 34,
                            height: 34,
                            borderRadius: 0.5,
                            bgcolor: 'common.white',
                            color: busy || active ? 'primary.main' : 'grey.700',
                            '&:hover': { bgcolor: 'grey.100' },
                        }}
                    >
                        <Icon name={icon} className="h-5 w-5" />
                    </IconButton>
                </span>
            </Tooltip>
        </div>
    );
}

/**
 * Fullscreen for a map's wrapper: the browser's fullscreen mode where it exists, otherwise
 * (e.g. iPhone Safari) the map fills the window. Esc closes either.
 * Returns { fullscreen, fallback, toggle }.
 */
function useMapFullscreen(wrapperRef) {
    const [nativeOn, setNativeOn] = useState(false);
    const [fallback, setFallback] = useState(false);
    const [portalTarget, setPortalTarget] = useState(null);

    useEffect(() => {
        const onChange = () => setNativeOn(document.fullscreenElement === wrapperRef.current);
        document.addEventListener('fullscreenchange', onChange);
        return () => document.removeEventListener('fullscreenchange', onChange);
    }, [wrapperRef]);

    useEffect(() => {
        if (!fallback) {
            return undefined;
        }
        const onKey = (event) => {
            if (event.key === 'Escape') {
                event.stopPropagation(); // close the map, not the dialog around it
                setFallback(false);
            }
        };
        document.addEventListener('keydown', onKey, true);
        return () => document.removeEventListener('keydown', onKey, true);
    }, [fallback]);

    const toggle = async () => {
        if (nativeOn) {
            await document.exitFullscreen?.();
            return;
        }
        if (fallback) {
            setFallback(false);
            return;
        }
        if (wrapperRef.current?.requestFullscreen) {
            try {
                await wrapperRef.current.requestFullscreen();
                return;
            } catch {
                // not allowed here: use the full-window view
            }
        }
        // Outside the sliding steps (their transform would trap a fixed element): the dialog's layer, or the page.
        setPortalTarget(wrapperRef.current?.closest('.MuiDialog-root') ?? document.body);
        setFallback(true);
    };

    return { fullscreen: nativeOn || fallback, fallback, portalTarget, toggle };
}

/** Re-measures the map when it goes in or out of fullscreen. */
function ResizeOnChange({ value }) {
    const map = useMap();

    useEffect(() => {
        const timer = setTimeout(() => map.invalidateSize(), 150);
        return () => clearTimeout(timer);
    }, [value, map]);

    return null;
}

/** Wrapper that fills the screen (or window) in fullscreen; the map inside takes all of it. */
function FullscreenFrame({ frameRef, fullscreen, fallback, portalTarget, children }) {
    const frame = (
        <Box
            ref={frameRef}
            sx={{
                position: 'relative',
                ...(fullscreen ? { bgcolor: 'background.paper', '& .leaflet-container': { height: '100% !important', borderRadius: 0, border: 0 } } : {}),
                ...(fullscreen && !fallback ? { width: '100%', height: '100%' } : {}),
                // Above MUI dialogs (z-index 1300) when the browser's fullscreen mode is unavailable.
                ...(fallback ? { position: 'fixed', inset: 0, zIndex: 1500 } : {}),
            }}
        >
            {children}
        </Box>
    );

    // The full-window view is moved out of transformed parents (the map is redrawn there).
    return fallback && portalTarget ? createPortal(frame, portalTarget) : frame;
}

function FlyTo({ target }) {
    const map = useMap();

    useEffect(() => {
        if (target) {
            map.flyTo([target.lat, target.lng], Math.max(map.getZoom(), 17), { duration: 0.8 });
        }
    }, [target, map]);

    return null;
}

const messageTone = { info: 'info.main', ok: 'success.main', warning: 'warning.main', error: 'error.main' };

/**
 * Editable geofence.
 * - Click the map or drag the pin to move the center; points on water are refused.
 * - Drag the white handle on the circle to resize it (the radius field stays optional). The whole circle is
 *   checked for water: partly over water shows a warning; mostly over water is refused (a drag snaps back).
 * - The corner button moves the center back to the default location (DEFAULT_CENTER, set in Settings).
 * onChange(lat, lng) receives values rounded to 7 decimals; onRadiusChange(metres);
 * onSurfaceChange('land' | 'water' | 'area-water' | 'unknown' | 'checking'): 'water' = the center is on water,
 * 'area-water' = most of the circle is.
 */
export function GeofencePicker({ latitude, longitude, radius, onChange, onRadiusChange, onSurfaceChange, className = 'h-72', followCenter = false }) {
    const markerRef = useRef(null);
    const [message, setMessage] = useState(null);
    const [locating, setLocating] = useState(false);
    const [flyTarget, setFlyTarget] = useState(null);
    const lastPick = useRef(null);
    const frameRef = useRef(null);
    const { fullscreen, fallback, portalTarget, toggle: toggleFullscreen } = useMapFullscreen(frameRef);

    const hasPoint = latitude !== '' && latitude !== null && longitude !== '' && longitude !== null && Number.isFinite(Number(latitude)) && Number.isFinite(Number(longitude));
    const center = hasPoint ? { lat: Number(latitude), lng: Number(longitude) } : DEFAULT_CENTER;
    const shownRadius = Math.max(0, Number(radius) || 0) || 100;

    const centerRef = useRef(center);
    centerRef.current = center;

    /** Checks the point first; only land (or an unreadable map) moves the center. */
    const tryPick = async (lat, lng) => {
        const request = { lat, lng };
        lastPick.current = request;
        setMessage({ tone: 'info', text: 'Checking the location...' });
        const surface = await checkSurface(lat, lng);

        if (lastPick.current !== request) {
            return false; // a newer pick replaced this one
        }

        if (surface === 'water') {
            setMessage({ tone: 'error', text: 'That spot is on water. Pick a point on land.' });
            // put the dragged pin back on the current center
            markerRef.current?.setLatLng([centerRef.current.lat, centerRef.current.lng]);
            return false;
        }

        setMessage(surface === 'unknown' ? { tone: 'info', text: 'Location set. (Could not confirm it is on land.)' } : { tone: 'ok', text: 'Location set.' });
        onChange(Number(lat).toFixed(7), Number(lng).toFixed(7));
        return true;
    };

    // Re-check the center and the whole circle whenever either changes (pin, typed radius, drag, edit form).
    // Waits until the change settles, so a drag is checked once it stops.
    useEffect(() => {
        if (!hasPoint) {
            onSurfaceChange?.('unknown');
            return undefined;
        }

        let cancelled = false;
        onSurfaceChange?.('checking');

        const timer = setTimeout(async () => {
            const surface = await checkSurface(center.lat, center.lng);
            if (cancelled) {
                return;
            }
            if (surface === 'water') {
                onSurfaceChange?.('water');
                setMessage({ tone: 'error', text: 'The activity center is on water. Move it onto land.' });
                return;
            }

            const area = await checkArea(center, shownRadius);
            if (cancelled) {
                return;
            }
            if (area.mostlyWater) {
                onSurfaceChange?.('area-water');
                setMessage({
                    tone: 'error',
                    area: true,
                    text: `Most of the geofence is over water (${area.water} of ${area.total} points). Make the radius smaller or move the pin.`,
                });
            } else if (area.water > 0) {
                onSurfaceChange?.(surface);
                setMessage({ tone: 'warning', area: true, text: `Part of the geofence is over water (${area.water} of ${area.total} points).` });
            } else {
                onSurfaceChange?.(surface);
                // Clear an earlier water warning; keep other messages (e.g. "Location set.").
                setMessage((current) =>
                    current?.area || current?.tone === 'info' ? { tone: 'ok', area: true, text: `The geofence (${Math.round(shownRadius)} m) is on land.` } : current,
                );
            }
        }, 350);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [hasPoint, center.lat, center.lng, shownRadius]);

    /** A drag that leaves the circle mostly over water snaps back to where it started. */
    const checkResize = async (meters, previous) => {
        if (meters === previous) {
            return;
        }
        setMessage({ tone: 'info', area: true, text: 'Checking the geofence area...' });
        const area = await checkArea(centerRef.current, meters);
        if (area.mostlyWater) {
            onRadiusChange?.(previous);
            setMessage({ tone: 'error', area: true, text: `A ${meters} m radius would be mostly over water, so it was set back to ${previous} m.` });
        }
    };

    const markerHandlers = useMemo(
        () => ({
            dragend() {
                const position = markerRef.current?.getLatLng();
                if (position) {
                    tryPick(position.lat, position.lng);
                }
            },
        }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [onChange],
    );

    /** Moves the center back to the default location. */
    const goToCampus = async () => {
        setLocating(true);
        setFlyTarget({ lat: DEFAULT_CENTER.lat, lng: DEFAULT_CENTER.lng });
        await tryPick(DEFAULT_CENTER.lat, DEFAULT_CENTER.lng);
        setMessage({ tone: 'ok', text: `Location set to ${DEFAULT_CENTER.label}.` });
        setLocating(false);
    };

    return (
        <div>
            <FullscreenFrame frameRef={frameRef} fullscreen={fullscreen} fallback={fallback} portalTarget={portalTarget}>
                <MapContainer
                    center={[center.lat, center.lng]}
                    zoom={15}
                    {...zoomByHand}
                    className={`w-full rounded-[5px] border border-slate-300 dark:border-slate-600 ${className}`}
                >
                    <TileLayer url={tileUrl} attribution={tileAttribution} maxZoom={zoomByHand.maxZoom} maxNativeZoom={19} />
                    <InvalidateOnShow />
                    {followCenter && <FollowCenter center={center} />}
                    <FlyTo target={flyTarget} />
                    <ClickToPlace onPick={tryPick} />
                    <ResizeOnChange value={fullscreen} />
                    <MapControls>
                        <ControlButton title={`Go to ${DEFAULT_CENTER.label}`} icon="locate" onClick={goToCampus} busy={locating} />
                        <ControlButton
                            title={fullscreen ? 'Exit fullscreen' : 'Fullscreen'}
                            icon={fullscreen ? 'minimize' : 'maximize'}
                            onClick={toggleFullscreen}
                            active={fullscreen}
                        />
                    </MapControls>
                    <Marker position={[center.lat, center.lng]} draggable eventHandlers={markerHandlers} ref={markerRef} />
                    {/* radius null: a pin only (the default location) */}
                    {radius !== null && <Circle center={[center.lat, center.lng]} radius={shownRadius} pathOptions={circleStyle} />}
                    {onRadiusChange && (
                        <ResizeHandle
                            center={center}
                            radius={shownRadius}
                            onResize={(meters) => {
                                setMessage(null);
                                onRadiusChange(meters);
                            }}
                            onResizeEnd={checkResize}
                        />
                    )}
                </MapContainer>
            </FullscreenFrame>
            <Typography variant="caption" component="p" role="status" sx={{ mt: 1, minHeight: 16, color: message ? messageTone[message.tone] : 'text.secondary' }}>
                {message ? message.text : onRadiusChange ? `Radius ${Math.round(shownRadius)} m. Drag the white handle on the circle to resize it.` : ''}
            </Typography>
        </div>
    );
}

const KIOSK_LABEL_SIDES = ['right', 'left', 'bottom', 'top'];

/** A map pin in the kiosk's own color (kiosks.color), smaller than the activity's blue one; faded while the kiosk is not running. */
const kioskIcon = (color, running) =>
    L.divIcon({
        className: '',
        html: `<svg width="24" height="34" viewBox="0 0 24 34" style="display:block;opacity:${running ? 1 : 0.55};filter:drop-shadow(0 1px 2px rgba(0,0,0,.45))"><path d="M12 1C5.9 1 1 5.9 1 12c0 8 11 21 11 21s11-13 11-21C23 5.9 18.1 1 12 1z" fill="${/^#[0-9a-f]{6}$/i.test(color ?? '') ? color : '#4b5563'}" stroke="#fff" stroke-width="1.5"/><circle cx="12" cy="12" r="4.2" fill="#fff"/></svg>`,
        iconSize: [24, 34],
        iconAnchor: [12, 33],
    });

/** The kiosks on a map: a pin in the kiosk's color, with its code. kiosks: [{ id, code, color, status, location }] */
function KioskMarkers({ kiosks }) {
    return kiosks.map((kiosk, index) => {
        // kiosks next to each other: their codes on different sides
        const side = KIOSK_LABEL_SIDES[index % KIOSK_LABEL_SIDES.length];
        const offset = { right: [12, -20], left: [-12, -20], bottom: [0, 2], top: [0, -34] }[side];

        return (
            <Marker key={kiosk.id} position={[kiosk.location.lat, kiosk.location.lng]} icon={kioskIcon(kiosk.color, kiosk.status === 'active')}>
                <MapTooltip key={side} permanent direction={side} offset={offset}>
                    <strong>{kiosk.code}</strong>
                </MapTooltip>
            </Marker>
        );
    });
}

/** Zooms to the area with its kiosks when one appears or is gone. */
function FitKiosks({ center, radius, kiosks }) {
    const map = useMap();
    const shown = kiosks.map((kiosk) => kiosk.id).join();

    useEffect(() => {
        if (shown) {
            // (no check-in area: around the kiosks only)
            const bounds = center ? L.latLng(center).toBounds(radius * 2) : L.latLngBounds([]);
            kiosks.forEach((kiosk) => bounds.extend([kiosk.location.lat, kiosk.location.lng]));
            map.fitBounds(bounds, { padding: [30, 30], maxZoom: 18 });
        }
        // not on every update of where they are
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [map, shown]);

    return null;
}

/**
 * Read-only geofence preview, with a fullscreen button; also with the activity's kiosks (KioskMarkers).
 * focus: { lat, lng } to open close up at (a kiosk), instead of the whole area; the area itself may then be missing.
 */
export function GeofencePreview({ latitude, longitude, radius, kiosks = [], focus = null, className = 'h-72' }) {
    const center = latitude === null || latitude === undefined ? null : [Number(latitude), Number(longitude)];
    const frameRef = useRef(null);
    const { fullscreen, fallback, portalTarget, toggle } = useMapFullscreen(frameRef);

    return (
        <FullscreenFrame frameRef={frameRef} fullscreen={fullscreen} fallback={fallback} portalTarget={portalTarget}>
            <MapContainer
                center={focus ? [focus.lat, focus.lng] : (center ?? [DEFAULT_CENTER.lat, DEFAULT_CENTER.lng])}
                zoom={focus ? 18 : 15}
                {...zoomByHand}
                className={`z-0 w-full rounded-[5px] border border-slate-300 bg-slate-50 dark:border-slate-600 dark:bg-slate-800/50 ${className}`}
            >
                <TileLayer url={tileUrl} attribution={tileAttribution} maxZoom={zoomByHand.maxZoom} maxNativeZoom={19} />
                <InvalidateOnShow />
                <ResizeOnChange value={fullscreen} />
                <MapControls>
                    <ControlButton title={fullscreen ? 'Exit fullscreen' : 'Fullscreen'} icon={fullscreen ? 'minimize' : 'maximize'} onClick={toggle} active={fullscreen} />
                </MapControls>
                {center && (
                    <>
                        <Marker position={center} />
                        <Circle center={center} radius={Number(radius) || 100} pathOptions={circleStyle} />
                    </>
                )}
                <KioskMarkers kiosks={kiosks} />
                {!focus && <FitKiosks center={center} radius={Number(radius) || 100} kiosks={kiosks} />}
            </MapContainer>
        </FullscreenFrame>
    );
}

const youStyle = { color: '#ffffff', weight: 3, fillColor: '#2563eb', fillOpacity: 1 };
const accuracyStyle = { color: '#2563eb', weight: 1, opacity: 0.4, fillColor: '#3b82f6', fillOpacity: 0.12 };
const lineStyle = { color: '#1d4ed8', weight: 2, dashArray: '6 8' };

/** Zooms to show the activity and the participant together; again whenever `fitKey` changes. */
function FitBoth({ site, me, fitKey }) {
    const map = useMap();
    const hasMe = Boolean(me);

    useEffect(() => {
        if (me && !site) {
            map.setView([me.lat, me.lng], 17);
        } else if (me) {
            map.fitBounds(L.latLngBounds([site.lat, site.lng], [me.lat, me.lng]), { padding: [40, 40], maxZoom: 17 });
        } else if (site) {
            map.setView([site.lat, site.lng], 16);
        }
        // Only when the activity changes, the first fix arrives or the button asks; not on every GPS update.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [map, site?.lat, site?.lng, hasMe, fitKey]);

    return null;
}

/**
 * Read-only map of an activity site (pin + geofence; with sitePhoto, tapping the pin shows the venue photo) and the participant's live position
 * (blue dot, accuracy circle and a dashed line to the site).
 * site: { lat, lng } or null (no activity site: only the participant is shown); me: { lat, lng, accuracy } or null while the location is unknown;
 * kiosks: the activity's kiosks to show (KioskMarkers).
 */
export function LiveLocationMap({ site, radius, me, siteLabel = 'Activity site', sitePhoto = null, meLabel = 'You are here', kiosks = [], className = 'h-72' }) {
    const frameRef = useRef(null);
    const [fitKey, setFitKey] = useState(0);
    const { fullscreen, fallback, portalTarget, toggle } = useMapFullscreen(frameRef);

    return (
        <FullscreenFrame frameRef={frameRef} fullscreen={fullscreen} fallback={fallback} portalTarget={portalTarget}>
            <MapContainer
                center={[(site ?? me ?? DEFAULT_CENTER).lat, (site ?? me ?? DEFAULT_CENTER).lng]}
                zoom={16}
                {...zoomByHand}
                className={`z-0 w-full rounded-[5px] border border-slate-300 bg-slate-50 dark:border-slate-600 dark:bg-slate-800/50 ${className}`}
            >
                <TileLayer url={tileUrl} attribution={tileAttribution} maxZoom={zoomByHand.maxZoom} maxNativeZoom={19} />
                <InvalidateOnShow />
                <ResizeOnChange value={fullscreen} />
                <FitBoth site={site} me={me} fitKey={fitKey} />
                <MapControls>
                    <ControlButton
                        title={me && site ? 'Show you and the activity' : me ? 'Show where you are' : 'Show the activity'}
                        icon="locate"
                        onClick={() => setFitKey((key) => key + 1)}
                    />
                    <ControlButton title={fullscreen ? 'Exit fullscreen' : 'Fullscreen'} icon={fullscreen ? 'minimize' : 'maximize'} onClick={toggle} active={fullscreen} />
                </MapControls>
                {site && <Circle center={[site.lat, site.lng]} radius={Number(radius) || 100} pathOptions={circleStyle} />}
                {site && (
                    <Marker position={[site.lat, site.lng]}>
                        <MapTooltip direction="top" offset={[0, -36]}>
                            {sitePhoto ? `${siteLabel} · tap for a photo` : siteLabel}
                        </MapTooltip>
                        {sitePhoto && (
                            <Popup maxWidth={260} minWidth={220}>
                                <img src={sitePhoto} alt={`Venue: ${siteLabel}`} style={{ width: '100%', height: 140, objectFit: 'cover', borderRadius: 5, display: 'block' }} />
                                <div style={{ marginTop: 6, fontWeight: 600 }}>{siteLabel}</div>
                            </Popup>
                        )}
                    </Marker>
                )}
                <KioskMarkers kiosks={kiosks} />
                {me && (
                    <>
                        {site && (
                            <Polyline
                                positions={[
                                    [me.lat, me.lng],
                                    [site.lat, site.lng],
                                ]}
                                pathOptions={lineStyle}
                            />
                        )}
                        {Number.isFinite(me.accuracy) && <Circle center={[me.lat, me.lng]} radius={me.accuracy} pathOptions={accuracyStyle} />}
                        <CircleMarker center={[me.lat, me.lng]} radius={8} pathOptions={youStyle}>
                            <MapTooltip direction="top" offset={[0, -8]}>
                                {meLabel}
                            </MapTooltip>
                        </CircleMarker>
                    </>
                )}
            </MapContainer>
        </FullscreenFrame>
    );
}
