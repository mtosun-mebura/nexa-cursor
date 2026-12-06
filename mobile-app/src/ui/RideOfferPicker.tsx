import React from 'react';
import { Image, Pressable, StyleSheet, Text, View, type ImageSourcePropType } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { formatEuroNl } from '../geo/route';
import type { QuoteOffer } from '../api/customer';
import { t } from '../i18n';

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
        return (
          <Pressable
            key={offer.id}
            onPress={() => onSelect(offer.id)}
            accessibilityRole="button"
            accessibilityState={{ selected }}
            style={[
              styles.row,
              {
                borderColor: selected ? '#FF8A00' : light ? '#E6E8EE' : 'rgba(255,255,255,0.12)',
                backgroundColor: light ? '#FFFFFF' : 'rgba(255,255,255,0.04)',
              },
            ]}
          >
            {photo ? (
              <Image
                source={light ? photo.light : photo.dark}
                style={styles.photo}
                resizeMode="contain"
              />
            ) : (
              <View style={styles.photo} />
            )}
            <View style={styles.copy}>
              <Text style={[styles.name, { color: ink }]} numberOfLines={1}>
                {t(offer.title || offer.service_class || 'Standaard')}
              </Text>
              {offer.subtitle ? (
                <Text style={[styles.sub, { color: muted }]} numberOfLines={2}>
                  {t(offer.subtitle)}
                </Text>
              ) : null}
            </View>
            <View style={styles.priceCol}>
              {oldPrice ? <Text style={[styles.old, { color: muted }]}>{oldPrice}</Text> : null}
              <Text style={styles.price}>{price}</Text>
              {selected ? <Ionicons name="checkmark-circle" size={18} color="#FF8A00" /> : null}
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
    marginBottom: 10,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    borderWidth: 1.5,
    borderRadius: 16,
    paddingHorizontal: 10,
    paddingVertical: 8,
    marginBottom: 8,
  },
  photo: {
    width: 92,
    height: 58,
  },
  copy: {
    flex: 1,
    minWidth: 0,
  },
  name: {
    fontSize: 16,
    fontWeight: '700',
  },
  sub: {
    fontSize: 12,
    marginTop: 2,
  },
  priceCol: {
    alignItems: 'flex-end',
    gap: 2,
  },
  price: {
    color: '#FF8A00',
    fontSize: 16,
    fontWeight: '700',
  },
  old: {
    fontSize: 12,
    textDecorationLine: 'line-through',
  },
});
