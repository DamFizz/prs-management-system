import L from 'leaflet';

/**
 * Live map on the attendance monitor (teachers and admins): a dot for everyone clocked in, with
 * their clock-in selfie when there is one, coloured by state. It only ever shows people who are
 * clocked in to the running session — nobody else, and nothing once they clock out.
 * The positions come from the monitor's own refresh (every 15 s), so this adds no extra requests.
 */
const TONES = {
    present: '#16a34a', returned: '#16a34a',
    outside: '#f59e0b', temporary_absence: '#f59e0b',
    suspected_ponteng: '#e5484d',
    signal_lost: '#8b8799',
};

const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

export function registerLiveMap(Alpine) {
    Alpine.data('liveMap', () => {
        // Leaflet objects stay outside Alpine's reactivity (proxies break them).
        let map = null;
        const markers = new Map();

        return {
        shown: 0,
        fitted: false,

        init() {
            window.addEventListener('prs:monitor', (e) => this.update(e.detail));
            window.addEventListener('prs:focus', (e) => this.focus(e.detail.id));
        },

        setup(cfg) {
            map = L.map(this.$refs.map, { zoomControl: true, attributionControl: true }).setView([cfg.lat, cfg.lng], 18);
            const esri = (path, extra = {}) => L.tileLayer(`https://server.arcgisonline.com/ArcGIS/rest/services/${path}/MapServer/tile/{z}/{y}/{x}`, { maxZoom: 20, maxNativeZoom: 19, ...extra });
            L.layerGroup([
                esri('World_Imagery', { attribution: 'Imagery &copy; Esri, Maxar, Earthstar Geographics' }),
                esri('Reference/World_Boundaries_and_Places'),
            ]).addTo(map);

            const style = { color: '#ff4fd8', fillColor: '#d100d1', fillOpacity: 0.12, weight: 2 };
            if (Array.isArray(cfg.boundary) && cfg.boundary.length >= 3) {
                L.polygon(cfg.boundary, style).addTo(map);
            } else {
                L.circle([cfg.lat, cfg.lng], { radius: cfg.radius, ...style }).addTo(map);
            }
            new ResizeObserver(() => map.invalidateSize()).observe(this.$refs.map);
        },

        icon(r) {
            const ring = TONES[r.state] ?? '#8b8799';
            const face = r.selfie
                ? `<img src="${esc(r.selfie)}" alt="" loading="lazy">`
                : `<span>${esc(r.initials)}</span>`;

            return L.divIcon({
                className: 'live-dot',
                html: `<div class="live-dot-face" style="--ring:${ring}">${face}</div><div class="live-dot-name">${esc(r.short)}</div>`,
                iconSize: [44, 58],
                iconAnchor: [22, 22],
            });
        },

        update(data) {
            if (!data?.map) return;
            if (!map) this.setup(data.map);

            const live = (data.records ?? []).filter((r) => r.lat !== null && r.lng !== null);
            const seen = new Set();
            for (const r of live) {
                seen.add(r.id);
                const key = `${r.state}|${r.selfie ?? ''}`;
                const existing = markers.get(r.id);
                if (existing) {
                    existing.marker.setLatLng([r.lat, r.lng]);
                    if (existing.key !== key) existing.marker.setIcon(this.icon(r));
                    existing.key = key;
                    existing.marker.setPopupContent(this.popup(r));
                } else {
                    const marker = L.marker([r.lat, r.lng], { icon: this.icon(r) }).addTo(map).bindPopup(this.popup(r));
                    markers.set(r.id, { marker, key });
                }
            }
            for (const [id, { marker }] of markers) {
                if (!seen.has(id)) {
                    marker.remove();
                    markers.delete(id);
                }
            }
            this.shown = live.length;

            // Frame everyone once; after that the teacher's own panning is left alone.
            // Someone who is already kilometres away doesn't shrink the hall to a speck; "Show all" finds them.
            if (!this.fitted && live.length) {
                const hall = L.latLng(data.map.lat, data.map.lng);
                const near = live.filter((r) => hall.distanceTo([r.lat, r.lng]) < 2000);
                const bounds = hall.toBounds(data.map.radius * 2 + 40);
                near.forEach((r) => bounds.extend([r.lat, r.lng]));
                map.fitBounds(bounds.pad(0.1), { maxZoom: 19 });
                this.fitted = true;
            }
        },

        popup(r) {
            return `<b>${esc(r.name)}</b><br>${esc(r.state_label)} · ${r.distance ?? '—'} m (±${r.accuracy ?? '—'} m)<br>Last seen ${esc(r.last_seen)} · <a href="${esc(r.url)}">Details</a>`;
        },

        // The pin button beside someone's name: bring the map into view, on them.
        focus(id) {
            const found = markers.get(id);
            if (!found) return;
            this.$root.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
            map.setView(found.marker.getLatLng(), Math.max(map.getZoom(), 18));
            found.marker.openPopup();
        },

        recenter() {
            const pts = [...markers.values()].map(({ marker }) => marker.getLatLng());
            if (pts.length) map.fitBounds(L.latLngBounds(pts).pad(0.25), { maxZoom: 19 });
        },
        };
    });
}
