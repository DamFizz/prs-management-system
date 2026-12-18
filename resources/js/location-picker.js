import L from 'leaflet';

// KV Balik Pulau area: where the map opens when no point is set yet.
const HOME = [5.3507, 100.235];

const cornerIcon = L.divIcon({
    className: '',
    html: '<div style="width:22px;height:22px;transform:translate(-11px,-11px);border-radius:9999px;background:#fff;border:3px solid #5b3a96;box-shadow:0 1px 4px rgba(0,0,0,.3)"></div>',
    iconSize: [0, 0],
});

const pinIcon = L.divIcon({
    className: '',
    html: '<div style="width:30px;height:30px;transform:translate(-15px,-30px)"><svg viewBox="0 0 24 24" width="30" height="30"><path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12Z" fill="#5b3a96" stroke="#fff" stroke-width="1.5"/><circle cx="12" cy="10" r="2.6" fill="#fff"/></svg></div>',
    iconSize: [0, 0],
});

/**
 * Map for setting an attendance location, like a maps app: search for a place, drag the pin, tap
 * the map, or use the phone's position. The circle shows who counts as "inside".
 * Map data and place search © OpenStreetMap contributors (Nominatim).
 */
export function registerLocationPicker(Alpine) {
    Alpine.data('locationPicker', (initial = {}) => ({
        lat: initial.lat ?? '',
        lng: initial.lng ?? '',
        radius: initial.radius ?? 60,
        // 'circle' = pin + radius; 'outline' = tap the hall's corners (for long halls).
        shape: initial.shape ?? 'circle',
        points: initial.points ?? [],
        polygon: null,
        corners: [],
        circleRadius: initial.radius ?? 60,
        locating: false,
        error: '',
        accuracy: null,
        query: '',
        searching: false,
        results: [],
        searched: false,
        map: null,
        marker: null,
        circle: null,

        init() {
            const hasPoint = this.lat && this.lng;
            const start = hasPoint ? [Number(this.lat), Number(this.lng)] : HOME;
            this.map = L.map(this.$refs.map, { zoomControl: true, attributionControl: true }).setView(start, hasPoint ? 18 : 15);
            // Satellite imagery (Esri World Imagery, free with credit) with road and place names on
            // top, so the hall and its car park are easy to recognise. "Map" switches to plain streets.
            const esri = (path, extra = {}) => L.tileLayer(`https://server.arcgisonline.com/ArcGIS/rest/services/${path}/MapServer/tile/{z}/{y}/{x}`, { maxZoom: 20, maxNativeZoom: 19, ...extra });
            const satellite = L.layerGroup([
                esri('World_Imagery', { attribution: 'Imagery &copy; Esri, Maxar, Earthstar Geographics' }),
                esri('Reference/World_Transportation', { opacity: 0.85 }),
                esri('Reference/World_Boundaries_and_Places'),
            ]);
            const streets = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 20,
                maxNativeZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            });
            satellite.addTo(this.map);
            L.control.layers({ Satellite: satellite, Map: streets }, null, { position: 'topright', collapsed: false }).addTo(this.map);

            this.map.on('click', (e) => (this.shape === 'outline' ? this.addCorner(e.latlng.lat, e.latlng.lng) : this.setPoint(e.latlng.lat, e.latlng.lng)));
            if (this.shape === 'outline') this.drawOutline();
            else if (hasPoint) this.draw();
            this.$watch('shape', (shape) => this.switchShape(shape));

            this.$watch('radius', () => this.draw());
            this.$watch('lat', () => this.draw());
            this.$watch('lng', () => this.draw());

            // The page animates in, so keep the map sized to its box (otherwise it opens off-centre).
            const center = () => this.map.invalidateSize({ pan: false });
            new ResizeObserver(center).observe(this.$refs.map);
            setTimeout(() => {
                center();
                this.map.setView(hasPoint ? [Number(this.lat), Number(this.lng)] : HOME, this.map.getZoom(), { animate: false });
            }, 700);
        },

        get hasPoint() {
            return this.shape === 'outline' ? this.points.length >= 3 : Boolean(Number(this.lat) && Number(this.lng));
        },

        get boundaryJson() {
            return this.shape === 'outline' && this.points.length >= 3 ? JSON.stringify(this.points) : '';
        },

        switchShape(shape) {
            if (shape === 'outline') {
                this.circleRadius = this.radius;
                this.radius = 10; // extra space around the drawn hall
                this.marker?.remove();
                this.circle?.remove();
                this.marker = this.circle = null;
                this.drawOutline();
            } else {
                this.radius = this.circleRadius || 60;
                this.clearOutlineLayers();
                if (this.points.length >= 3) {
                    const [cLat, cLng] = this.centre();
                    this.setPoint(cLat, cLng);
                }
                this.draw();
            }
        },

        addCorner(lat, lng) {
            if (this.points.length >= 20) return;
            this.points = [...this.points, [Number(lat.toFixed(7)), Number(lng.toFixed(7))]];
            this.drawOutline();
        },

        undoCorner() {
            this.points = this.points.slice(0, -1);
            this.drawOutline();
        },

        clearCorners() {
            this.points = [];
            this.drawOutline();
        },

        centre() {
            const lats = this.points.map((p) => p[0]);
            const lngs = this.points.map((p) => p[1]);
            return [(Math.min(...lats) + Math.max(...lats)) / 2, (Math.min(...lngs) + Math.max(...lngs)) / 2];
        },

        clearOutlineLayers() {
            this.polygon?.remove();
            this.polygon = null;
            this.corners.forEach((c) => c.remove());
            this.corners = [];
        },

        drawOutline() {
            this.clearOutlineLayers();
            if (!this.points.length) return;
            const style = { color: '#ff4fd8', fillColor: '#d100d1', fillOpacity: 0.22, weight: 3 };
            this.polygon = (this.points.length >= 3 ? L.polygon(this.points, style) : L.polyline(this.points, style)).addTo(this.map);
            this.corners = this.points.map((p, i) => {
                const m = L.marker(p, { icon: cornerIcon, draggable: true, autoPan: true }).addTo(this.map);
                m.on('drag', () => {
                    const ll = m.getLatLng();
                    this.points[i] = [Number(ll.lat.toFixed(7)), Number(ll.lng.toFixed(7))];
                    this.polygon.setLatLngs(this.points);
                });
                m.on('dragend', () => (this.points = [...this.points]));
                return m;
            });
            if (this.points.length >= 3) {
                const [cLat, cLng] = this.centre();
                this.lat = cLat.toFixed(7);
                this.lng = cLng.toFixed(7);
            }
        },

        setPoint(lat, lng) {
            this.lat = Number(lat).toFixed(7);
            this.lng = Number(lng).toFixed(7);
        },

        draw() {
            if (this.shape === 'outline' || !this.hasPoint) return;
            const point = [Number(this.lat), Number(this.lng)];
            const style = { color: '#ff4fd8', fillColor: '#d100d1', fillOpacity: 0.18, weight: 2 };

            if (!this.marker) {
                this.marker = L.marker(point, { icon: pinIcon, draggable: true, autoPan: true }).addTo(this.map);
                this.marker.on('dragend', () => {
                    const p = this.marker.getLatLng();
                    this.setPoint(p.lat, p.lng);
                });
                this.circle = L.circle(point, { ...style, radius: Number(this.radius) || 60, interactive: false }).addTo(this.map);
            } else {
                this.marker.setLatLng(point);
                this.circle.setLatLng(point).setRadius(Number(this.radius) || 60);
            }
        },

        // Place search (only when the user presses Search: Nominatim allows no type-ahead).
        async search() {
            const q = this.query.trim();
            if (q.length < 3 || this.searching) return;
            this.searching = true;
            this.error = '';
            try {
                const url = 'https://nominatim.openstreetmap.org/search?' + new URLSearchParams({
                    format: 'jsonv2', q, countrycodes: 'my', limit: '6', addressdetails: '0',
                    viewbox: '99.6,7.4,104.6,1.2', // prefer Peninsular Malaysia
                });
                const res = await fetch(url, { headers: { 'Accept-Language': 'ms,en' } });
                this.results = res.ok ? (await res.json()).map((r) => ({ name: r.display_name, lat: Number(r.lat), lng: Number(r.lon) })) : [];
            } catch {
                this.results = [];
                this.error = 'Search is not available right now. Tap the map instead.';
            }
            this.searched = true;
            this.searching = false;
        },

        pick(result) {
            if (this.shape === 'circle') this.setPoint(result.lat, result.lng);
            this.map.setView([result.lat, result.lng], 18);
            this.searched = false;
            setTimeout(() => (this.results = []), 250); // after the list has closed
        },

        useCurrent() {
            if (!('geolocation' in navigator)) {
                this.error = 'This browser cannot access GPS.';
                return;
            }
            this.locating = true;
            this.error = '';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.locating = false;
                    this.accuracy = Math.round(pos.coords.accuracy);
                    if (this.shape === 'circle') this.setPoint(pos.coords.latitude, pos.coords.longitude);
                    this.map.setView([pos.coords.latitude, pos.coords.longitude], 19);
                },
                (err) => {
                    this.locating = false;
                    this.error = err.code === 1 ? 'Location permission is blocked for this site.' : 'Could not get your location.';
                },
                { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
            );
        },
    }));
}
