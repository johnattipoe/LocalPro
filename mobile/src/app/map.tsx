import { Pressable, StyleSheet, View, useWindowDimensions } from 'react-native';
import { Image } from 'expo-image';
import { AppPage, EmptyState } from '@/components/app-page';
import { LocalizedText as Text } from '@/localized-text';
import { useRouter } from 'expo-router';
import { useApiData } from '@/features/shared/use-api-data';
import { colors } from '@/theme/tokens';

type MapData = { professionals: { id: number; name: string; profession: string; city: string; location_latitude: number; location_longitude: number; rating: number }[]; pagination: { total: number } };
export default function MapScreen() {
  const router = useRouter();
  const { width: windowWidth } = useWindowDimensions();
  const { data, loading, error, reload } = useApiData<MapData>('/api/mobile/customer/services?view=map');
  const mapWidth = Math.min(windowWidth - 32, 620);
  const centerLat = data?.professionals.length ? data.professionals.reduce((sum, pro) => sum + pro.location_latitude, 0) / data.professionals.length : 6.6;
  const centerLng = data?.professionals.length ? data.professionals.reduce((sum, pro) => sum + pro.location_longitude, 0) / data.professionals.length : 0.5;
  const zoom = 9;
  const worldSize = 256 * 2 ** zoom;
  const project = (lat: number, lng: number) => {
    const limitedLat = Math.max(-85.0511, Math.min(85.0511, lat));
    return { x: (lng + 180) / 360 * worldSize, y: (1 - Math.log(Math.tan(limitedLat * Math.PI / 180) + 1 / Math.cos(limitedLat * Math.PI / 180)) / Math.PI) / 2 * worldSize };
  };
  const center = project(centerLat, centerLng);
  const tileSize = 256;
  const startX = Math.floor(center.x / tileSize) - 1;
  const startY = Math.floor(center.y / tileSize) - 1;
  const tiles = Array.from({ length: 9 }, (_, index) => {
    const rawX = startX + index % 3; const tileY = startY + Math.floor(index / 3); const count = 2 ** zoom;
    const tileX = (rawX % count + count) % count;
    return { key: `${tileX}-${tileY}`, x: rawX * tileSize - center.x + mapWidth / 2, y: tileY * tileSize - center.y + 165, url: `https://tile.openstreetmap.org/${zoom}/${tileX}/${tileY}.png` };
  }).filter((tile) => Number(tile.key.split('-')[1]) >= 0 && Number(tile.key.split('-')[1]) < 2 ** zoom);
  const openMap = (pro: MapData['professionals'][number]) => router.push({ pathname: '/professional/[providerId]', params: { providerId: String(pro.id) } } as never);
  return <AppPage title="Professionals on the map" subtitle="Explore professionals who added a public business location." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={styles.banner}><Text style={styles.bannerTitle}>Local professionals</Text><Text style={styles.bannerText}>Tap a pin to view that professional’s LocalPro profile.</Text></View>
    {data?.professionals.length ? <View style={[styles.map, { width: mapWidth }]}>{tiles.map((tile) => <Image key={tile.key} source={{ uri: tile.url, headers: { 'User-Agent': 'LocalProMobile/1.0 (+https://localpro-hhm5.onrender.com/contact)' } }} cachePolicy="disk" contentFit="fill" style={[styles.tile, { left: tile.x, top: tile.y }]} />)}{data.professionals.map((pro) => { const point = project(pro.location_latitude, pro.location_longitude); const left = point.x - center.x + mapWidth / 2; const top = point.y - center.y + 165; if (left < 0 || left > mapWidth || top < 0 || top > 330) return null; return <Pressable key={pro.id} onPress={() => router.push({ pathname: '/professional/[providerId]', params: { providerId: String(pro.id) } } as never)} style={[styles.marker, { left: Math.max(2, Math.min(mapWidth - 30, left - 13)), top: Math.max(2, Math.min(306, top - 13)) }]}><Text style={styles.markerText}>●</Text></Pressable>; })}<Text style={styles.attribution}>© OpenStreetMap contributors</Text></View> : null}
    {!loading && !data?.professionals.length ? <EmptyState>No professionals have shared map coordinates yet. Browse the full directory to find available services.</EmptyState> : null}
    {data?.professionals.map((pro) => <Pressable key={pro.id} onPress={() => openMap(pro)} style={styles.card}><View style={styles.pin}><Text style={styles.pinText}>⌖</Text></View><View style={styles.copy}><Text style={styles.name}>{pro.name}</Text><Text style={styles.detail}>{pro.profession} · {pro.city}</Text><Text style={styles.rating}>★ {Number(pro.rating).toFixed(1)}</Text></View><Text style={styles.open}>Open map ›</Text></Pressable>)}
  </AppPage>;
}
const styles = StyleSheet.create({ banner: { padding: 15, gap: 5, borderRadius: 16, backgroundColor: '#eaf1ff' }, bannerTitle: { color: colors.ink, fontSize: 12, fontWeight: '900' }, bannerText: { color: colors.muted, fontSize: 10, lineHeight: 15 }, map: { height: 330, overflow: 'hidden', alignSelf: 'center', borderRadius: 16, backgroundColor: '#e2e9ec' }, tile: { position: 'absolute', width: 256, height: 256 }, marker: { position: 'absolute', width: 27, height: 27, alignItems: 'center', justifyContent: 'center', borderRadius: 14, borderWidth: 2, borderColor: colors.white, backgroundColor: colors.green }, markerText: { color: colors.white, fontSize: 13 }, attribution: { position: 'absolute', right: 4, bottom: 3, paddingHorizontal: 4, paddingVertical: 2, backgroundColor: 'rgba(255,255,255,.9)', color: '#333', fontSize: 8 }, card: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 13, borderWidth: 1, borderColor: colors.line, borderRadius: 15, backgroundColor: colors.white }, pin: { width: 38, height: 38, alignItems: 'center', justifyContent: 'center', borderRadius: 13, backgroundColor: '#e6f7ef' }, pinText: { color: colors.green, fontSize: 22 }, copy: { flex: 1, gap: 3 }, name: { color: colors.ink, fontSize: 11, fontWeight: '900' }, detail: { color: colors.muted, fontSize: 9 }, rating: { color: '#b77a00', fontSize: 9 }, open: { color: colors.blue, fontSize: 9, fontWeight: '900' } });
