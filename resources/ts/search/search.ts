import { Heart, createIcons } from 'lucide';

const favoriteToggles = Array.from(document.querySelectorAll<HTMLButtonElement>('[data-favorite-btn]'));

favoriteToggles.forEach((button) => {
    button.addEventListener('click', async (event) => {
        event.preventDefault();
        const form = button.closest<HTMLFormElement>('[data-favorite-toggle]');
        if (!form) return;

        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const isFavorited = button.classList.contains('is-favorited');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: new FormData(form),
            });

            if (!response.ok) {
                throw new Error('Request failed');
            }

            const data = await response.json() as { favorited: boolean };
            button.classList.toggle('is-favorited', data.favorited);
            const icon = button.querySelector<HTMLElement>('[data-lucide]');
            if (icon) icon.dataset.lucide = data.favorited ? 'heart' : 'heart';
            const label = button.querySelector('span');
            if (label) label.textContent = data.favorited ? 'Saved' : 'Save';
            button.setAttribute('aria-label', data.favorited ? 'Remove from saved' : 'Save to favorites');
            createIcons({ icons: { Heart }, attrs: { 'stroke-width': 1.8 }, root: button });
        } catch (error) {
            console.error('Favorite toggle failed:', error);
        }
    });
});

const locationButton = document.querySelector<HTMLButtonElement>('[data-provider-search] [data-use-my-location]:not([data-map-use-my-location])');
const locationStatus = document.querySelector<HTMLElement>('[data-location-status]');

locationButton?.addEventListener('click', () => {
    if (!navigator.geolocation) {
        if (locationStatus) locationStatus.textContent = 'Location is not available in this browser. You can still search by town.';
        return;
    }

    locationButton.disabled = true;
    if (locationStatus) locationStatus.textContent = 'Getting your location…';

    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            const latInput = document.querySelector<HTMLInputElement>('input[name="lat"]');
            const lngInput = document.querySelector<HTMLInputElement>('input[name="lng"]');
            if (latInput) latInput.value = coords.latitude.toFixed(7);
            if (lngInput) lngInput.value = coords.longitude.toFixed(7);
            const radiusInput = document.querySelector<HTMLInputElement>('input[name="radius"]');
            if (radiusInput && !radiusInput.value) radiusInput.value = '20';
            latInput?.dispatchEvent(new Event('change'));
            if (locationStatus) locationStatus.textContent = 'Location added. Select Search professionals to apply the radius.';
            locationButton.disabled = false;
        },
        (error) => {
            if (locationStatus) {
                locationStatus.textContent = error.code === error.PERMISSION_DENIED
                    ? 'Location permission was denied. Allow location access or search by town.'
                    : 'Could not get your location. Check your connection or search by town.';
            }
            locationButton.disabled = false;
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    );
});