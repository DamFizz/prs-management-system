import L from 'leaflet';

/**
 * Map for setting an attendance location: tap the map or use the device's current position,
 * and see the geofence radius drawn around it. Map data © OpenStreetMap contributors.
 */
export function registerLocationPicker(Alpine) {
    Alpine.data('locationPicker', (initial = {}) => ({
        lat: initial.lat ?? '',
        lng: initial.lng ?? '',
        radius: initial.radius ?? 50,
        locating: false,
        error: '',
        accuracy: null,
        map: null,
        marker: null,
        circle: null,

        init() {
            const start = this.lat && this.lng ? [Number(this.lat), Number(this.lng)] : [4.2105, 101.9758];
            this.map = L.map(this.$refs.map, { zoomControl: true, attributionControl: true }).setView(start, this.lat ? 18 : 6);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(this.map);

            this.map.on('click', (e) => this.setPoint(e.latlng.lat, e.latlng.lng));
            if (this.lat && this.lng) this.draw();

            this.$watch('radius', () => this.draw());
            this.$watch('lat', () => this.draw());
            this.$watch('lng', () => this.draw());
            setTimeout(() => this.map.invalidateSize(), 200);
        },

        setPoint(lat, lng) {
            this.lat = Number(lat).toFixed(7);
            this.lng = Number(lng).toFixed(7);
        },

        draw() {
            const lat = Number(this.lat);
            const lng = Number(this.lng);
            if (!lat || !lng) return;
            const point = [lat, lng];
            const style = { color: '#512477', fillColor: '#b34c91', fillOpacity: 0.15, weight: 2 };
            if (!this.marker) {
                this.marker = L.circleMarker(point, { radius: 6, color: '#35145c', fillColor: '#35145c', fillOpacity: 1 }).addTo(this.map);
                this.circle = L.circle(point, { ...style, radius: Number(this.radius) || 50 }).addTo(this.map);
            } else {
                this.marker.setLatLng(point);
                this.circle.setLatLng(point).setRadius(Number(this.radius) || 50);
            }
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
                    this.setPoint(pos.coords.latitude, pos.coords.longitude);
                    this.map.setView([pos.coords.latitude, pos.coords.longitude], 18);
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
