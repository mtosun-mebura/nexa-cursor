import React from 'react';
import { Image, Pressable, StyleSheet, Text, View, type ImageSourcePropType } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { formatEuroNl } from '../geo/route';
import type { QuoteOffer } from '../api/customer';
import { t } from '../i18n';

const CARD_COPY: Record<string, { passengers: string; max_suitcases: number; suitcase_note: string; extra: string }> = {
  standard: { passengers: '1–4 personen', max_suitcases: 2, suitcase_note: '± 23 kg per stuk', extra: '' },
  luxury: { passengers: '1–4 personen', max_suitcases: 3, suitcase_note: '', extra: 'Extra comfort & meer beenruimte' },
  van: { passengers: '1–8 personen', max_suitcases: 8, suitcase_note: '± 23 kg per stuk', extra: '' },
  vip: { passengers: '1–8 personen', max_suitcases: 6, suitcase_note: '', extra: 'Privé en ruim' },
  electric: { passengers: '1–4 personen', max_suitcases: 2, suitcase_note: '', extra: 'Elektrisch rijden' },
  wheelchair: { passengers: '1–8 personen', max_suitcases: 4, suitcase_note: '', extra: 'Met oprijplaat' },
  bus: { passengers: 'Meer dan 8 personen', max_suitcases: 12, suitcase_note: '', extra: '' },
};

const IMAGES: Record<string, { light: ImageSourcePropType; dark: ImageSourcePropType }> = {
  standard: {
    light: require('../../assets/vehicles/standaard-bmw-5-serie-light.webp'),
    dark: require('../../assets/vehicles/standaard-bmw-5-serie-dark.webp'),
  },
  luxury: {
    light: require('../../assets/vehicles/luxe-mercedes-s-klasse-light.webp'),
    dark: require('../../assets/vehicles/luxe-mercedes-s-klasse-dark.webp'),
  },
  van: {
    light: require('../../assets/vehicles/busje-mercedes-v-klasse-light.webp'),
    dark: require('../../assets/vehicles/busje-mercedes-v-klasse-dark.webp'),
  },
  vip: {
    light: require('../../assets/vehicles/vip-maybach-stijl-light.webp'),
    dark: require('../../assets/vehicles/vip-maybach-stijl-dark.webp'),
  },
  electric: {
    light: require('../../assets/vehicles/elektrisch-tesla-model-s-light.webp'),
    dark: require('../../assets/vehicles/elektrisch-tesla-model-s-dark.webp'),
  },
  wheelchair: {
    light: require('../../assets/vehicles/rolstoeltaxi-mercedes-sprinter-light.webp'),
    dark: require('../../assets/vehicles/rolstoeltaxi-mercedes-sprinter-dark.webp'),
  },
};

type Props = {
  offers: QuoteOffer[];
  selectedId: string | null;
  light: boolean;
  ink: string;
  muted: string;
  onSelect: (id: string) => void;
};

export function RideOfferPicker({ offers, selectedId, light, ink, muted, onSelect }: Props) {
  if (offers.length === 0) return null;

  return (
    <View>
      <Text style={[styles.title, { color: ink }]}>{t('Aanbieding')}</Text>
      {offers.map((offer) => {
        const selected = offer.id === selectedId;
        const key = offer.service_class || '';
        const photo = IMAGES[key];
        const price = offer.price != null ? formatEuroNl(Number(offer.price)) : '';
        const oldPrice =
          offer.old_price != null && offer.price != null && Number(offer.old_price) > Number(offer.price)
            ? formatEuroNl(Number(offer.old_price))
            : null;
        const preset = CARD_COPY[key];
        const suitcases = Number(offer.max_suitcases || 0) > 0
          ? Number(offer.max_suitcases)
          : (preset?.max_suitcases ?? 0);
        const extra = (offer.extra || preset?.extra || '').trim();
        const note = (offer.suitcase_note || preset?.suitcase_note || '').trim();
        const passengers = (offer.passengers_label || preset?.passengers || '').trim();
        const eta = Number(offer.eta_minutes || 0);
        const cardBg = light ? '#FFFFFF' : 'rgba(8, 18, 40, 0.72)';
        const fade = light
          ? (['rgba(255,255,255,0)', 'rgba(255,255,255,0)', '#FFFFFF'] as const)
          : (['rgba(10,23,48,0)', 'rgba(10,23,48,0)', '#0A1730'] as const);

        return (
          <Pressable
            key={offer.id}
            onPress={() => onSelect(offer.id)}
            accessibilityRole="button"
            accessibilityState={{ selected }}
            style={[
              styles.row,
              {
                borderColor: selected ? '#FF8A00' : light ? '#E6E8EE' : 'rgba(255,255,255,0.14)',
                backgroundColor: cardBg,
              },
            ]}
          >
            <View style={styles.photoWrap}>
              {photo ? (
                <Image
                  source={light ? photo.light : photo.dark}
                  style={styles.photo}
                  resizeMode="contain"
                />
              ) : (
                <View style={[styles.photo, { backgroundColor: cardBg }]} />
              )}
              <LinearGradient
                colors={fade}
                locations={[0.62, 0.86, 1]}
                start={{ x: 0, y: 0.5 }}
                end={{ x: 1, y: 0.5 }}
                style={StyleSheet.absoluteFill}
                pointerEvents="none"
              />
            </View>
            <View style={styles.copy}>
              <Text style={[styles.name, { color: ink }]}>
                {t(offer.title || 'Standaard')}
              </Text>
              {passengers ? (
                <View style={styles.metaRow}>
                  <Ionicons name="person" size={11} color={muted} />
                  <Text style={[styles.meta, { color: muted }]}>{t(passengers)}</Text>
                </View>
              ) : null}
              {extra ? (
                <View style={styles.metaRow}>
                  <Ionicons name="sparkles" size={11} color={muted} />
                  <Text style={[styles.meta, { color: muted }]}>{t(extra)}</Text>
                </View>
              ) : null}
              {suitcases > 0 ? (
                <View style={styles.metaRow}>
                  <Ionicons name="briefcase" size={11} color={muted} />
                  <View style={styles.metaCopy}>
                    <Text style={[styles.meta, { color: muted }]}>
                      {t('Max. {count} koffers', { count: suitcases })}
                    </Text>
                    {note ? <Text style={[styles.note, { color: muted }]}>{t(note)}</Text> : null}
                  </View>
                </View>
              ) : null}
            </View>
            <View style={[styles.divider, { backgroundColor: light ? '#E6E8EE' : 'rgba(255,255,255,0.12)' }]} />
            <View style={styles.priceCol}>
              {oldPrice ? <Text style={[styles.old, { color: muted }]}>{oldPrice}</Text> : null}
              <Text style={[styles.price, { color: ink }]}>{price}</Text>
              {eta > 0 ? (
                <View style={[styles.eta, { backgroundColor: light ? '#F4F6FA' : 'rgba(255,255,255,0.08)' }]}>
                  <Ionicons name="time" size={12} color={ink} />
                  <Text style={[styles.etaText, { color: ink }]}>{t('{count} min', { count: eta })}</Text>
                </View>
              ) : null}
            </View>
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  title: {
    fontSize: 18,
    fontWeight: '700',
    textAlign: 'center',
    marginBottom: 12,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    borderWidth: 1.5,
    borderRadius: 18,
    paddingLeft: 0,
    paddingRight: 8,
    paddingVertical: 0,
    marginBottom: 10,
    height: 102,
    overflow: 'hidden',
  },
  photoWrap: {
    width: 138,
    height: 102,
    flexShrink: 0,
    overflow: 'hidden',
  },
  photo: {
    width: '100%',
    height: 118,
    marginTop: -16,
  },
  copy: {
    flex: 1,
    minWidth: 0,
    justifyContent: 'center',
    paddingVertical: 6,
    gap: 1,
  },
  name: {
    fontSize: 16,
    fontWeight: '700',
    lineHeight: 20,
  },
  metaRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 6,
  },
  metaCopy: {
    flex: 1,
    minWidth: 0,
  },
  meta: {
    flex: 1,
    fontSize: 11,
    lineHeight: 14,
  },
  note: {
    fontSize: 10,
    lineHeight: 13,
  },
  divider: {
    width: 1,
    alignSelf: 'stretch',
    marginVertical: 8,
    marginHorizontal: -5,
  },
  priceCol: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 8,
    paddingHorizontal: 2,
    gap: 1,
  },
  eta: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    borderRadius: 999,
    paddingHorizontal: 8,
    paddingVertical: 4,
  },
  etaText: {
    fontSize: 12,
    fontWeight: '600',
  },
  price: {
    fontSize: 18,
    fontWeight: '800',
  },
  old: {
    fontSize: 12,
    textDecorationLine: 'line-through',
  },
});
