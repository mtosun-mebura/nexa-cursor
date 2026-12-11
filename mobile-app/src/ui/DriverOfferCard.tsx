import { t, dateLocale } from '../i18n';
import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Animated,
  Easing,
  Linking,
  Pressable,
  StyleSheet,
  Text,
  View,
  type StyleProp,
  type TextStyle,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import type { DispatchOffer, DispatchOfferRide, DriverActiveRide } from '../api/driver';
import {
  driverPriceDisplay,
  isMarketplaceOffer,
  isMarketplaceRide,
  isRidePaid,
  rideChannelKind,
  rideChannelLabel,
  rideRequiresPaymentBeforeComplete,
} from '../api/driver';
import { ColorPalette } from '../config';
import { formatEuroNl, visiblePlaceName } from '../geo/route';
import { hexAlpha, useDriverAccent } from '../theme/driverAccent';
import { useTheme, useThemeColors } from '../theme/ThemeContext';

const OVERDUE_RED = '#EF4444';
const GREEN = '#22C55E';
const STOP_BLUE = '#3DB4FF';
const DROP_ORANGE = '#FF8900';

/** HD blauwe stop-ring (ophalen). */
function BlueStopIcon({ size = 16 }: { size?: number }) {
  const ring = Math.max(2.5, size * 0.2);
  return (
    <View
      style={{
        width: size,
        height: size,
        borderRadius: size / 2,
        borderWidth: ring,
        borderColor: STOP_BLUE,
        backgroundColor: 'transparent',
        shadowColor: STOP_BLUE,
        shadowOpacity: 0.85,
        shadowRadius: 5,
        shadowOffset: { width: 0, height: 0 },
      }}
      accessibilityElementsHidden
    />
  );
}

/** HD oranje druppel/pin (afzetten). */
function OrangeDropIcon({ size = 18 }: { size?: number }) {
  return (
    <View
      style={{
        width: size,
        height: size,
        alignItems: 'center',
        justifyContent: 'center',
        shadowColor: DROP_ORANGE,
        shadowOpacity: 0.9,
        shadowRadius: 6,
        shadowOffset: { width: 0, height: 0 },
      }}
      accessibilityElementsHidden
    >
      <Ionicons name="location" size={size} color={DROP_ORANGE} />
    </View>
  );
}

/** Flikkerende stip vóór “Ophaalmoment verlopen” (alleen eigen klant). */
function OverdueFlickerDot() {
  const opacity = useRef(new Animated.Value(1)).current;
  useEffect(() => {
    const anim = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, { toValue: 0.15, duration: 450, useNativeDriver: true }),
        Animated.timing(opacity, { toValue: 1, duration: 450, useNativeDriver: true }),
      ])
    );
    anim.start();
    return () => anim.stop();
  }, [opacity]);

  return (
    <Animated.View
      style={{
        width: 7,
        height: 7,
        borderRadius: 999,
        backgroundColor: '#FCA5A5',
        marginRight: 6,
        opacity,
      }}
      accessibilityElementsHidden
    />
  );
}

function stripPostalAndCountry(part: string): string {
  return part
    .replace(/\b\d{4}\s?[A-Za-z]{2}\b/g, '')
    .replace(/\b(nederland|netherlands|nl)\b/gi, '')
    .replace(/\s{2,}/g, ' ')
    .replace(/^[\s,]+|[\s,]+$/g, '')
    .trim();
}

function compactAddress(address?: string | null): string {
  const text = String(address || '').trim();
  if (!text) return '';
  const parts = text
    .split(',')
    .map((p) => stripPostalAndCountry(p.trim()))
    .filter(Boolean);
  if (!parts.length) return text;
  if (parts.length === 1) return parts[0];
  return `${parts[0]}, ${parts[parts.length - 1]}`;
}

function splitAddress(address?: string | null): { main: string; sub: string } {
  const text = String(address || '').trim();
  if (!text) return { main: '—', sub: '' };
  const comma = text.indexOf(',');
  if (comma > 0 && comma < text.length - 1) {
    return { main: text.slice(0, comma).trim(), sub: text.slice(comma + 1).trim() };
  }
  return { main: text, sub: '' };
}

function formatPickupLabel(iso?: string | null): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleString(dateLocale(), {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function formatDistanceKm(km?: number | null): string | null {
  if (km == null || !Number.isFinite(Number(km))) return null;
  return `${String(km).replace('.', ',')} km`;
}

function formatDurationMins(ride?: DispatchOfferRide | null): string | null {
  if (!ride) return null;
  let mins: number | null = null;
  if (ride.duration_seconds != null && Number.isFinite(Number(ride.duration_seconds))) {
    mins = Math.max(0, Math.round(Number(ride.duration_seconds) / 60));
  } else if (ride.duration_minutes != null && Number.isFinite(Number(ride.duration_minutes))) {
    mins = Math.max(0, Math.round(Number(ride.duration_minutes)));
  }
  if (mins == null) return null;
  const hours = Math.floor(mins / 60);
  const rest = mins % 60;
  if (hours <= 0) return `${rest} min`;
  if (rest <= 0) return `${hours} u`;
  return `${hours} u ${rest} min`;
}

function baggageLines(ride?: DispatchOfferRide | null): string[] {
  const items = ride?.baggage?.items || [];
  if (items.length) {
    return items.map((i) => `${i.label} × ${i.qty}`);
  }
  const summary = String(ride?.baggage?.summary || '').trim();
  if (!summary || /^geen$/i.test(summary)) return ['Geen'];
  return summary
    .split(',')
    .map((part) => part.trim())
    .filter(Boolean);
}

type TripVariant = 'active' | 'scheduled' | 'overdue' | 'completed';

type OfferModeProps = {
  offer: DispatchOffer;
  ride?: never;
  variant?: never;
  busy?: boolean;
  highlighted?: boolean;
  onHighlightEnd?: () => void;
  /** Eén keer openen (nieuwe rit via melding). Handmatig inklappen blijft daarna gelden. */
  expandOnce?: boolean;
  /** Als gezet: alleen dit aanbod staat open, de andere aanvragen blijven in de lijst. */
  soloOfferId?: number | null;
  /** Geannuleerd: grijs, rood label, geen actieknoppen, start ingeklapt. */
  cancelled?: boolean;
  /** Handmatig weghalen van een geannuleerde aanvraagkaart. */
  onDismissCancelled?: () => void;
  fallbackVehicleLabel?: string | null;
  fallbackVehicleName?: string | null;
  onAccept?: () => void;
  onDecline?: () => void;
  onStart?: never;
  onComplete?: never;
  onOpenMaps?: never;
  onChat?: never;
  onCancel?: never;
  onArchive?: never;
  onProposePickup?: never;
  onRelease?: never;
};

type TripModeProps = {
  offer?: never;
  ride: DriverActiveRide;
  variant: TripVariant;
  busy?: boolean;
  highlighted?: boolean;
  onHighlightEnd?: () => void;
  expandOnce?: boolean;
  /** Meldt de uitklapstand aan de lijst (om andere kaarten te verbergen). */
  onExpandedChange?: (expanded: boolean) => void;
  fallbackVehicleLabel?: string | null;
  fallbackVehicleName?: string | null;
  onAccept?: never;
  onDecline?: never;
  onDismissCancelled?: never;
  onStart?: () => void;
  onComplete?: () => void;
  onOpenMaps?: () => void;
  onChat?: () => void;
  /** Knipper bij ongelezen chatbericht van de klant. */
  chatAttention?: boolean;
  onCancel?: () => void;
  onArchive?: () => void;
  archived?: boolean;
  onProposePickup?: () => void;
  onRelease?: () => void;
};

export type DriverOfferCardProps = OfferModeProps | TripModeProps;

/** Laatst afgemaakte chauffeursbedrag per rit, ook als de kaart even uit de lijst was. */
const lastDriverAmountByRide = new Map<number, number>();

/** Telt het bedrag op (ongeveer 750 ms) als hetzelfde aanbod omhoog gaat. Eerste keer direct. */
function RollingEuro({
  amount,
  rideId,
  style,
}: {
  amount: number;
  rideId: number;
  style?: StyleProp<TextStyle>;
}) {
  const anim = useRef(new Animated.Value(amount)).current;
  const [shown, setShown] = useState(amount);

  useEffect(() => {
    const previous = lastDriverAmountByRide.get(rideId);
    const next = amount;
    let listener: string | null = null;
    let running: Animated.CompositeAnimation | null = null;

    const snap = (value: number) => {
      anim.stopAnimation();
      anim.setValue(value);
      setShown(value);
      lastDriverAmountByRide.set(rideId, value);
    };

    if (previous == null || !(next > previous + 0.009)) {
      snap(next);
      return;
    }

    anim.setValue(previous);
    setShown(previous);
    listener = anim.addListener(({ value }) => {
      setShown(Math.round(value * 100) / 100);
    });
    running = Animated.timing(anim, {
      toValue: next,
      duration: 750,
      easing: Easing.out(Easing.cubic),
      useNativeDriver: false,
    });
    running.start(({ finished }) => {
      if (listener) anim.removeListener(listener);
      listener = null;
      if (finished) {
        setShown(next);
        lastDriverAmountByRide.set(rideId, next);
      }
    });

    return () => {
      running?.stop();
      if (listener) anim.removeListener(listener);
    };
  }, [amount, anim, rideId]);

  return <Text style={style}>{formatEuroNl(shown)}</Text>;
}

/** Blijft behouden bij tab-wissels; nieuwe kaarten starten ingeklapt. */
const cardExpandedByKey = new Map<string, boolean>();
/** Handmatig ingeklapt: een latere render mag die kaart niet opnieuw openduwen. */
const collapsedByUser = new Set<string>();

export function driverOfferExpandKey(offerId: number): string {
  return `offer-${offerId}`;
}

/** Zet de kaart al open vóór de eerste paint, tenzij de chauffeur haar zelf heeft ingeklapt. */
export function primeDriverCardExpand(key: string): void {
  if (!key || collapsedByUser.has(key)) return;
  cardExpandedByKey.set(key, true);
}

/** Klik op een rit: altijd openen, ook als die eerder handmatig was ingeklapt. */
export function forceDriverCardExpand(key: string): void {
  if (!key) return;
  collapsedByUser.delete(key);
  cardExpandedByKey.set(key, true);
}

function cardExpandKey(props: DriverOfferCardProps): string {
  if (props.offer) return driverOfferExpandKey(Number(props.offer.id));
  return `ride-${props.ride.id}`;
}

export function DriverOfferCard(
  props: DriverOfferCardProps & { onLayout?: View['props']['onLayout'] }
) {
  const colors = useThemeColors();
  const { colorScheme } = useTheme();
  const accent = useDriverAccent();
  const styles = useMemo(
    () => makeStyles(colors, accent.hex, colorScheme === 'light'),
    [colors, accent.hex, colorScheme]
  );
  const expandKey = cardExpandKey(props);
  const expandOnce = !!props.expandOnce;
  const [expanded, setExpanded] = useState(() => {
    if (collapsedByUser.has(expandKey)) return false;
    return cardExpandedByKey.get(expandKey) ?? false;
  });

  // Na remount (andere tab → terug) de opgeslagen stand herstellen.
  useEffect(() => {
    if (collapsedByUser.has(expandKey)) {
      setExpanded(false);
      return;
    }
    setExpanded(cardExpandedByKey.get(expandKey) ?? false);
  }, [expandKey]);

  const onExpandedChangeRef = useRef(props.offer ? undefined : props.onExpandedChange);
  onExpandedChangeRef.current = props.offer ? undefined : props.onExpandedChange;
  useEffect(() => {
    onExpandedChangeRef.current?.(expanded);
  }, [expanded]);

  const isCancelledOffer = !!props.offer && !!props.cancelled;

  // Geannuleerde kaarten altijd ingeklapt starten (chauffeur ziet adres + rood label).
  useEffect(() => {
    if (!isCancelledOffer) return;
    collapsedByUser.add(expandKey);
    cardExpandedByKey.set(expandKey, false);
    setExpanded(false);
  }, [isCancelledOffer, expandKey]);

  // Alleen de rit uit de melding: één keer uitklappen, daarna niet opnieuw forceren.
  useEffect(() => {
    if (isCancelledOffer) return;
    if (!expandOnce || collapsedByUser.has(expandKey)) return;
    cardExpandedByKey.set(expandKey, true);
    setExpanded(true);
  }, [expandOnce, expandKey, isCancelledOffer]);

  const soloOfferId = props.offer ? props.soloOfferId : null;
  useEffect(() => {
    if (isCancelledOffer) return;
    if (!props.offer || soloOfferId == null || soloOfferId <= 0) return;
    if (Number(props.offer.id) === soloOfferId) {
      if (collapsedByUser.has(expandKey)) return;
      cardExpandedByKey.set(expandKey, true);
      setExpanded(true);
      return;
    }
    cardExpandedByKey.set(expandKey, false);
    setExpanded(false);
  }, [soloOfferId, expandKey, isCancelledOffer]);

  function toggleExpanded() {
    setExpanded((prev) => {
      const next = !prev;
      cardExpandedByKey.set(expandKey, next);
      if (next) collapsedByUser.delete(expandKey);
      else collapsedByUser.add(expandKey);
      return next;
    });
  }

  const isTrip = !props.offer;
  const offer = props.offer;
  const ride: DispatchOfferRide | undefined = isTrip ? props.ride : offer?.ride;
  const tripVariant = isTrip ? props.variant : undefined;
  const busy = props.busy;
  const highlighted = !!props.highlighted;
  const onHighlightEndRef = useRef(props.onHighlightEnd);
  onHighlightEndRef.current = props.onHighlightEnd;
  const highlightOpacity = useRef(new Animated.Value(0)).current;
  const [highlightActive, setHighlightActive] = useState(false);

  useEffect(() => {
    if (!highlighted) {
      highlightOpacity.setValue(0);
      setHighlightActive(false);
      return;
    }
    setHighlightActive(true);
    highlightOpacity.setValue(0);
    const flash = (to: number) =>
      Animated.timing(highlightOpacity, {
        toValue: to,
        duration: 180,
        useNativeDriver: false,
      });
    const anim = Animated.sequence([
      flash(1),
      flash(0),
      flash(1),
      flash(0),
      flash(1),
      flash(0),
    ]);
    anim.start(({ finished }) => {
      setHighlightActive(false);
      if (finished) onHighlightEndRef.current?.();
    });
    return () => {
      anim.stop();
    };
  }, [highlighted, highlightOpacity]);

  const chatAttention = isTrip && !!props.chatAttention;
  const chatPulse = useRef(new Animated.Value(1)).current;
  useEffect(() => {
    if (!chatAttention) {
      chatPulse.stopAnimation();
      chatPulse.setValue(1);
      return;
    }
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(chatPulse, {
          toValue: 0.35,
          duration: 450,
          useNativeDriver: true,
        }),
        Animated.timing(chatPulse, {
          toValue: 1,
          duration: 450,
          useNativeDriver: true,
        }),
      ])
    );
    loop.start();
    return () => {
      loop.stop();
      chatPulse.setValue(1);
    };
  }, [chatAttention, chatPulse]);

  const marketplace = isTrip
    ? isMarketplaceRide(props.ride)
    : isMarketplaceOffer(offer!) ||
      !!ride?.fee_breakdown?.is_marketplace ||
      !!ride?.is_nexa_suite;
  const network = !!ride?.is_network_ride || !!ride?.fee_breakdown?.is_network;

  const pickupOverdue = isTrip
    ? tripVariant === 'overdue'
    : !!(
        offer?.is_pickup_overdue ||
        ride?.is_pickup_overdue ||
        offer?.is_waiting ||
        ride?.is_scheduled_overdue
      );
  // Eigen tenant + network: overdue-acties. Marktplaats niet.
  const showOverdueUi = pickupOverdue && !marketplace;

  const pickup = splitAddress(ride?.pickup_address);
  const dropoff = splitAddress(ride?.dropoff_address);
  const pickupPlace = visiblePlaceName(ride?.pickup_place_name, ride?.pickup_address);
  const dropoffPlace = visiblePlaceName(ride?.dropoff_place_name, ride?.dropoff_address);
  const pickupCompact = compactAddress(ride?.pickup_address);
  const dropoffCompact = compactAddress(ride?.dropoff_address);
  const distance = formatDistanceKm(ride?.distance_km);
  const duration = formatDurationMins(ride);
  const passengers = Number(ride?.passengers || 0);
  const passengersLabel = passengers > 0 ? String(passengers) : null;
  const phone = String(ride?.customer_phone || '').trim();
  const kind = rideChannelKind(ride);
  const kindLabel = rideChannelLabel(ride);
  const kindBadgeStyle =
    kind === 'network'
      ? styles.badgeNetwork
      : kind === 'contract'
        ? styles.badgeContract
        : kind === 'marketplace'
          ? styles.badgeMarketplace
          : styles.badgeTaxi;
  const kindTextStyle =
    kind === 'network'
      ? styles.badgeNetworkText
      : kind === 'contract'
        ? styles.badgeContractText
        : kind === 'marketplace'
          ? styles.badgeMarketplaceText
          : styles.badgeTaxiText;

  const isAccepted =
    isTrip &&
    !showOverdueUi &&
    tripVariant !== 'active' &&
    tripVariant !== 'completed' &&
    ride?.status === 'accepted';
  const isCompletedTrip = isTrip && (tripVariant === 'completed' || ride?.status === 'completed');
  const statusBadgeLabel = isCancelledOffer
    ? null
    : isTrip
    ? isCompletedTrip
      ? t("Afgerond")
      : tripVariant === 'active'
      ? t("Onderweg")
      : showOverdueUi
        ? t("Ophaalmoment verlopen")
        : isAccepted
          ? t("Geaccepteerd")
          : t("Gepland")
    : null;

  const primaryLabel = t("Accepteren");
  const secondaryLabel = t("Weigeren");
  const baggage = baggageLines(ride);
  const showBaggage = baggage.length > 0 && !(baggage.length === 1 && baggage[0] === 'Geen');
  const showMetrics = true;
  const showStats = showMetrics || showBaggage;
  const showOfferSecondary = !isTrip && !marketplace && !isCancelledOffer;
  const showOfferActions = !isTrip && !isCancelledOffer && !!props.onAccept;
  const rideCancelled =
    isCancelledOffer ||
    String(ride?.status || '') === 'cancelled' ||
    String(ride?.status || '') === 'no_show';
  // Verlopen ophaalmoment of geannuleerd: geen start/navigeer/voorstel/vrijgeven.
  const freezeTripActions = isTrip && (showOverdueUi || rideCancelled) && !isCompletedTrip;
  const canStart =
    isTrip &&
    !freezeTripActions &&
    ride?.status === 'accepted' &&
    !!props.onStart;
  const startBlockedUntilEnRoute =
    canStart &&
    ride?.require_en_route_before_start !== false &&
    ride?.en_route_to_pickup !== true;
  const needsPickupPin =
    !!ride?.pickup_confirmation?.requires_pin || ride?.pickup_confirmation?.method === 'pin';
  const canComplete =
    isTrip && !freezeTripActions && tripVariant === 'active' && !canStart && !!props.onComplete;
  const canCancel =
    isTrip &&
    !freezeTripActions &&
    !!ride?.can_cancel_with_reason &&
    !!props.onCancel &&
    !isCompletedTrip;
  // Afgeronde ritten: archiefknop hieronder. Verlopen/teruggezet: in overdue-actieblok.
  const canArchive = isCompletedTrip && !!props.onArchive;
  const canOpenMaps = !!props.onOpenMaps && !isCompletedTrip && !freezeTripActions;
  const canChat =
    isTrip &&
    !freezeTripActions &&
    !isCompletedTrip &&
    !!props.onChat &&
    (ride?.status === 'accepted' ||
      ride?.status === 'assigned' ||
      tripVariant === 'active' ||
      tripVariant === 'scheduled' ||
      tripVariant === 'overdue');
  const fee = ride?.fee_breakdown;
  const prices = driverPriceDisplay({ quotedPrice: ride?.quoted_price, fee });
  const primaryAmount = prices.primary != null && Number.isFinite(prices.primary) ? prices.primary : null;
  const amountRideId = Number(ride?.id || 0);
  const revealCustomer = isTrip || !marketplace;
  const cardBorder = accent.border;

  return (
    <View
      onLayout={props.onLayout}
      style={[
        styles.card,
        {
          borderColor: isCancelledOffer
            ? OVERDUE_RED
            : showOverdueUi
              ? OVERDUE_RED
              : isCompletedTrip
                ? colors.muted
                : cardBorder,
        },
        showOverdueUi && styles.cardOverdue,
        isCompletedTrip && styles.cardCompleted,
        isCancelledOffer && styles.cardCancelled,
      ]}
      pointerEvents={isCancelledOffer ? 'box-none' : 'auto'}
    >
      {highlightActive ? (
        <Animated.View
          pointerEvents="none"
          style={[styles.highlightRing, { opacity: highlightOpacity }]}
        />
      ) : null}
      <View
        style={[
          styles.accentBar,
          {
            backgroundColor: isCancelledOffer || showOverdueUi
              ? OVERDUE_RED
              : network
                ? '#3B82F6'
                : accent.hex,
          },
        ]}
      />

      <Pressable
        onPress={toggleExpanded}
        style={styles.header}
        accessibilityRole="button"
        accessibilityState={{ expanded }}
      >
        <View style={styles.headerText}>
          <View style={styles.badgeRow}>
            {isCancelledOffer ? (
              <View style={[styles.badge, styles.badgeDanger]}>
                <Text style={styles.badgeDangerText}>{t("Geannuleerd")}</Text>
              </View>
            ) : null}
            {showOverdueUi && !isTrip && !isCancelledOffer ? (
              <View style={[styles.badge, styles.badgeDanger]}>
                <OverdueFlickerDot />
                <Text style={styles.badgeDangerText}>{t("Ophaalmoment verlopen")}</Text>
              </View>
            ) : null}
            {!isCancelledOffer ? (
              <View style={[styles.badge, kindBadgeStyle, { maxWidth: '78%' }]}>
                <Text style={kindTextStyle} numberOfLines={1}>
                  {kindLabel}
                </Text>
              </View>
            ) : null}
            {isTrip && isRidePaid(ride) && kind !== 'contract' ? (
              <View style={[styles.badge, styles.badgeSuccess]}>
                <Text style={styles.badgeSuccessText}>{t("Betaald")}</Text>
              </View>
            ) : null}
            {statusBadgeLabel ? (
              <View
                style={[
                  styles.badge,
                  showOverdueUi
                    ? styles.badgeDanger
                    : isCompletedTrip
                      ? styles.badgeNeutral
                      : isAccepted
                      ? styles.badgeSuccess
                      : tripVariant === 'active'
                        ? styles.badgeActive
                        : styles.badgeNeutral,
                ]}
              >
                {showOverdueUi ? <OverdueFlickerDot /> : null}
                <Text
                  style={
                    showOverdueUi
                      ? styles.badgeDangerText
                      : isCompletedTrip
                        ? styles.badgeNeutralText
                        : isAccepted
                        ? styles.badgeSuccessText
                        : tripVariant === 'active'
                          ? styles.badgeActiveText
                          : styles.badgeNeutralText
                  }
                >
                  {statusBadgeLabel}
                </Text>
              </View>
            ) : null}
          </View>
          {!marketplace ? (
            <Text style={styles.title}>Rit #{ride?.id ?? offer?.id}</Text>
          ) : null}
          {ride?.pickup_at ? (
            <Text style={[styles.meta, marketplace && styles.metaProminent]}>
              {formatPickupLabel(ride.pickup_at)}
            </Text>
          ) : null}
          {!expanded && (pickupCompact || dropoffCompact || pickupPlace || dropoffPlace) ? (
            <View style={styles.collapsedRoute}>
              {pickupCompact || pickupPlace ? (
                <View style={styles.collapsedStopRow}>
                  <View style={styles.collapsedIconCol}>
                    <BlueStopIcon size={15} />
                    {dropoffCompact || dropoffPlace ? (
                      <View style={styles.collapsedRail} />
                    ) : null}
                  </View>
                  <View style={styles.collapsedStopText}>
                    {pickupPlace ? (
                      <>
                        <Text
                          style={[
                            styles.collapsedPlace,
                            isCancelledOffer && styles.cancelledMutedText,
                          ]}
                          numberOfLines={1}
                        >
                          {pickupPlace}
                        </Text>
                        {pickupCompact ? (
                          <Text
                            style={[
                              styles.collapsedAddr,
                              isCancelledOffer && styles.cancelledMutedText,
                            ]}
                            numberOfLines={1}
                          >
                            {pickupCompact}
                          </Text>
                        ) : null}
                      </>
                    ) : (
                      <Text
                        style={[
                          styles.collapsedPlace,
                          isCancelledOffer && styles.cancelledMutedText,
                        ]}
                        numberOfLines={1}
                      >
                        {pickupCompact}
                      </Text>
                    )}
                  </View>
                </View>
              ) : null}
              {dropoffCompact || dropoffPlace ? (
                <View style={styles.collapsedStopRow}>
                  <View style={styles.collapsedIconCol}>
                    <OrangeDropIcon size={17} />
                  </View>
                  <View style={styles.collapsedStopText}>
                    {dropoffPlace ? (
                      <>
                        <Text
                          style={[
                            styles.collapsedPlace,
                            isCancelledOffer && styles.cancelledMutedText,
                          ]}
                          numberOfLines={1}
                        >
                          {dropoffPlace}
                        </Text>
                        {dropoffCompact ? (
                          <Text
                            style={[
                              styles.collapsedAddr,
                              isCancelledOffer && styles.cancelledMutedText,
                            ]}
                            numberOfLines={1}
                          >
                            {dropoffCompact}
                          </Text>
                        ) : null}
                      </>
                    ) : (
                      <Text
                        style={[
                          styles.collapsedPlace,
                          isCancelledOffer && styles.cancelledMutedText,
                        ]}
                        numberOfLines={1}
                      >
                        {dropoffCompact}
                      </Text>
                    )}
                  </View>
                </View>
              ) : null}
            </View>
          ) : null}
          {!expanded &&
          ride?.rating?.rated &&
          ride.rating.stars != null &&
          Number(ride.rating.stars) >= 1 ? (
            <View style={styles.collapsedRating}>
              <View style={styles.collapsedStars}>
                {[1, 2, 3, 4, 5].map((n) => (
                  <Ionicons
                    key={n}
                    name={n <= Number(ride.rating?.stars) ? 'star' : 'star-outline'}
                    size={14}
                    color={n <= Number(ride.rating?.stars) ? '#F5B301' : colors.muted}
                  />
                ))}
              </View>
              {ride.rating.comment ? (
                <Text style={styles.collapsedRatingComment} numberOfLines={2}>
                  {ride.rating.comment}
                </Text>
              ) : null}
            </View>
          ) : null}
        </View>
        <View style={styles.headerRight}>
          {!expanded && primaryAmount != null && !isCancelledOffer ? (
            <View style={styles.collapsedPriceCol}>
              <RollingEuro amount={primaryAmount} rideId={amountRideId} style={styles.collapsedPrice} />
            </View>
          ) : null}
          <View style={styles.chevron}>
            <Ionicons
              name={expanded ? 'chevron-up' : 'chevron-down'}
              size={15}
              color={colors.muted}
            />
          </View>
        </View>
      </Pressable>

      {expanded ? (
        <View style={styles.body}>
          <View style={styles.route}>
            <View style={styles.routeRail} />
            <View style={[styles.routeStop, styles.routeStopFirst]}>
              <View style={styles.routeHead}>
                <View style={styles.dotOuter}>
                  <BlueStopIcon size={18} />
                </View>
                <Text style={styles.routeLabel}>{t("Ophalen")}</Text>
              </View>
              <View style={styles.routeAddress}>
                {pickupPlace ? <Text style={styles.routePlace}>{pickupPlace}</Text> : null}
                <Text style={pickupPlace ? styles.routeMainMuted : styles.routeMain}>
                  {pickup.main}
                </Text>
                {pickup.sub ? <Text style={styles.routeSub}>{pickup.sub}</Text> : null}
              </View>
            </View>
            <View style={[styles.routeStop, styles.routeStopLast]}>
              <View style={styles.routeHead}>
                <View style={styles.dotOuter}>
                  <OrangeDropIcon size={20} />
                </View>
                <Text style={styles.routeLabel}>{t("Afzetten")}</Text>
              </View>
              <View style={styles.routeAddress}>
                {dropoffPlace ? <Text style={styles.routePlace}>{dropoffPlace}</Text> : null}
                <Text style={dropoffPlace ? styles.routeMainMuted : styles.routeMain}>
                  {dropoff.main}
                </Text>
                {dropoff.sub ? <Text style={styles.routeSub}>{dropoff.sub}</Text> : null}
              </View>
            </View>
          </View>

          <View style={[styles.contactCard, !revealCustomer && styles.contactCardAmountOnly]}>
            {revealCustomer ? (
              <View style={styles.contactLeft}>
                <Text style={styles.contactName} numberOfLines={2}>
                  {ride?.customer_name || '—'}
                </Text>
                {phone ? (
                  <Pressable
                    onPress={() => Linking.openURL(`tel:${phone.replace(/[^\d+]/g, '')}`)}
                    hitSlop={6}
                    style={styles.callBtn}
                    accessibilityRole="button"
                    accessibilityLabel={t('Bel klant')}
                  >
                    <Ionicons name="call" size={14} color="#FFFFFF" />
                    <Text style={styles.callBtnText}>{t('Bellen')}</Text>
                  </Pressable>
                ) : null}
              </View>
            ) : null}
            {primaryAmount != null ? (
              <View style={[styles.priceBlock, revealCustomer ? styles.priceBlockEnd : styles.priceBlockCenter]}>
                <Text style={styles.priceLabel}>{t('Bedrag')}</Text>
                <RollingEuro amount={primaryAmount} rideId={amountRideId} style={styles.price} />
              </View>
            ) : null}
          </View>

          {showStats ? (
            <View style={styles.stats}>
              {showMetrics ? (
                <View style={styles.metricsRow}>
                  <View style={styles.metric}>
                    <Ionicons name="navigate-outline" size={14} color={colors.muted} />
                    <Text style={styles.metricValue}>{distance || '—'}</Text>
                    <Text style={styles.metricLabel}>{t("afstand")}</Text>
                  </View>
                  <View style={styles.metricDivider} />
                  <View style={styles.metric}>
                    <Ionicons name="time-outline" size={14} color={colors.muted} />
                    <Text style={styles.metricValue}>{duration || '—'}</Text>
                    <Text style={styles.metricLabel}>{t("rijtijd")}</Text>
                  </View>
                  <View style={styles.metricDivider} />
                  <View style={styles.metric}>
                    <Ionicons name="people-outline" size={14} color={colors.muted} />
                    <Text style={styles.metricValue}>{passengersLabel || '—'}</Text>
                    <Text style={styles.metricLabel}>
                      {Number(passengersLabel) === 1 ? 'persoon' : 'personen'}
                    </Text>
                  </View>
                </View>
              ) : null}
              {showBaggage ? (
                <View style={[styles.baggageBlock, showMetrics && styles.baggageBlockSpaced]}>
                  <Text style={styles.baggageHeading}>{t("Bagage")}</Text>
                  <View style={styles.baggageChips}>
                    {baggage.map((line, index) => (
                      <View key={`${index}-${line}`} style={styles.baggageChip}>
                        <Text style={styles.baggageChipText}>{line}</Text>
                      </View>
                    ))}
                  </View>
                </View>
              ) : null}
            </View>
          ) : null}
        </View>
      ) : null}

      <View style={[styles.actions, !expanded && styles.actionsCollapsed]}>
        {isTrip ? (
          <>
            {isCompletedTrip ? (
              <View style={styles.doneBanner} accessibilityRole="text">
                <View style={styles.doneBannerDot} />
                <View style={styles.activeBannerCopy}>
                  <Text style={styles.doneBannerTitle}>{t("Rit is afgerond")}</Text>
                  <Text style={styles.activeBannerText}>{t("Deze rit is voltooid.")}</Text>
                </View>
              </View>
            ) : null}
            {expanded &&
            isCompletedTrip &&
            ride?.rating?.rated &&
            ride.rating.stars != null &&
            Number(ride.rating.stars) >= 1 ? (
              <View style={styles.expandedRating} accessibilityRole="text">
                <Text style={styles.expandedRatingLabel}>{t('Beoordeling')}</Text>
                <View style={styles.collapsedStars}>
                  {[1, 2, 3, 4, 5].map((n) => (
                    <Ionicons
                      key={n}
                      name={n <= Number(ride.rating?.stars) ? 'star' : 'star-outline'}
                      size={18}
                      color={n <= Number(ride.rating?.stars) ? '#F5B301' : colors.muted}
                    />
                  ))}
                </View>
                {ride.rating.comment ? (
                  <Text style={styles.expandedRatingComment}>{ride.rating.comment}</Text>
                ) : null}
              </View>
            ) : null}
            {freezeTripActions ? (
              <View style={styles.cancelledActions}>
                {showOverdueUi && (props.onProposePickup || props.onRelease || props.onArchive) ? (
                  <>
                    {props.onProposePickup ? (
                      <Pressable
                        style={[styles.btn, styles.btnPrimary, styles.btnFull, busy && styles.btnDisabled]}
                        disabled={busy}
                        onPress={props.onProposePickup}
                      >
                        <Text style={styles.btnPrimaryText}>{t('Nieuw tijdstip voorstellen')}</Text>
                      </Pressable>
                    ) : null}
                    {props.onRelease ? (
                      <Pressable
                        style={[styles.btn, styles.btnGhost, styles.btnFull, busy && styles.btnDisabled]}
                        disabled={busy}
                        onPress={props.onRelease}
                      >
                        <Text style={styles.btnGhostText}>{t('Vrijgeven')}</Text>
                      </Pressable>
                    ) : null}
                    {props.onArchive ? (
                      <Pressable
                        style={[styles.btn, styles.btnGhost, styles.btnFull, busy && styles.btnDisabled]}
                        disabled={busy}
                        onPress={props.onArchive}
                      >
                        <Text style={styles.btnGhostText}>{t('Naar archief')}</Text>
                      </Pressable>
                    ) : null}
                  </>
                ) : (
                  <View style={styles.cancelledBanner} accessibilityRole="text">
                    <Text style={styles.cancelledBannerText}>{t("Niet beschikbaar")}</Text>
                  </View>
                )}
              </View>
            ) : null}
            {canComplete ? (
              <View style={styles.activeBanner} accessibilityRole="text">
                <View style={styles.activeBannerDot} />
                <View style={styles.activeBannerCopy}>
                  <Text style={styles.activeBannerTitle}>{t("Rit is actief")}</Text>
                  <Text style={styles.activeBannerText}>{t("Klant is onderweg naar de bestemming.")}</Text>
                </View>
              </View>
            ) : null}
            {canCancel ? (
              <Pressable
                style={[styles.btn, styles.btnGhost, busy && styles.btnDisabled]}
                disabled={busy}
                onPress={props.onCancel}
              >
                <Text style={styles.btnGhostText}>{t("Annuleren")}</Text>
              </Pressable>
            ) : null}
            {canOpenMaps ? (
              <Pressable
                style={[styles.btn, styles.btnGhost, busy && styles.btnDisabled]}
                disabled={busy}
                onPress={props.onOpenMaps}
              >
                <View style={styles.btnInner}>
                  <Ionicons
                    name={tripVariant === 'active' ? 'flag-outline' : 'navigate-outline'}
                    size={16}
                    color={colors.text}
                  />
                  <Text style={styles.btnGhostText}>
                    {tripVariant === 'active' ? t("Afzetten") : t("Ophalen")}
                  </Text>
                </View>
              </Pressable>
            ) : null}
            {canChat ? (
              <Pressable
                style={[
                  styles.btn,
                  chatAttention ? styles.btnChatAttention : styles.btnGhost,
                  busy && styles.btnDisabled,
                ]}
                disabled={busy}
                onPress={props.onChat}
                accessibilityRole="button"
                accessibilityLabel={
                  chatAttention ? t('Chat — nieuw bericht') : t('Chat')
                }
              >
                <Animated.View
                  style={[styles.btnInner, { opacity: chatAttention ? chatPulse : 1 }]}
                >
                  <Ionicons
                    name={chatAttention ? 'chatbubble-ellipses' : 'chatbubble-ellipses-outline'}
                    size={16}
                    color={chatAttention ? '#FFFFFF' : colors.text}
                  />
                  <Text
                    style={
                      chatAttention ? styles.btnChatAttentionText : styles.btnGhostText
                    }
                  >
                    {t('Chat')}
                  </Text>
                  {chatAttention ? <View style={styles.chatDot} /> : null}
                </Animated.View>
              </Pressable>
            ) : null}
            {canStart ? (
              <View style={styles.startActionWrap}>
                <Pressable
                  style={[
                    styles.btn,
                    styles.btnPrimary,
                    styles.btnFull,
                    (busy || startBlockedUntilEnRoute) && styles.btnDisabled,
                  ]}
                  disabled={busy || startBlockedUntilEnRoute}
                  onPress={props.onStart}
                  accessibilityState={{ disabled: busy || startBlockedUntilEnRoute }}
                  accessibilityHint={
                    startBlockedUntilEnRoute
                      ? t('Tik eerst op Ophalen om de rit te starten')
                      : undefined
                  }
                >
                  <Text
                    style={[
                      styles.btnPrimaryText,
                      startBlockedUntilEnRoute ? styles.btnPrimaryTextMuted : null,
                    ]}
                  >
                    {needsPickupPin ? t("Klant opgehaald — voer code in") : t("Klant opgehaald rit starten")}
                  </Text>
                </Pressable>
                {startBlockedUntilEnRoute ? (
                  <Text style={styles.startBlockedHint}>
                    {t('Tik eerst op Ophalen om de rit te starten')}
                  </Text>
                ) : null}
              </View>
            ) : null}
            {canComplete ? (
              <Pressable
                style={[styles.btn, styles.btnPrimary, busy && styles.btnDisabled]}
                disabled={busy}
                onPress={props.onComplete}
              >
                <Text style={styles.btnPrimaryText}>
                  {rideRequiresPaymentBeforeComplete(ride) ? t("Betalen") : t("Rit afronden")}
                </Text>
              </Pressable>
            ) : null}
            {canArchive ? (
              <Pressable
                style={[styles.btn, styles.btnGhost, styles.btnFull, busy && styles.btnDisabled]}
                disabled={busy}
                onPress={props.onArchive}
              >
                <Text style={styles.btnGhostText}>
                  {props.archived ? t("Terugzetten") : t("Naar archief")}
                </Text>
              </Pressable>
            ) : null}
          </>
        ) : isCancelledOffer ? (
          <View style={styles.cancelledActions}>
            <View style={styles.cancelledBanner} accessibilityRole="text">
              <Text style={styles.cancelledBannerText}>{t("Niet beschikbaar")}</Text>
            </View>
            {props.onDismissCancelled ? (
              <Pressable
                style={styles.cancelledDismissBtn}
                onPress={props.onDismissCancelled}
                accessibilityRole="button"
                accessibilityLabel={t('Verwijderen')}
              >
                <Text style={styles.cancelledDismissText}>{t('Verwijderen')}</Text>
              </Pressable>
            ) : null}
          </View>
        ) : showOfferActions ? (
          <>
            {showOfferSecondary ? (
              <Pressable
                style={[styles.btn, styles.btnGhost, busy && styles.btnDisabled]}
                disabled={busy}
                onPress={props.onDecline}
              >
                <Text style={styles.btnGhostText}>{secondaryLabel}</Text>
              </Pressable>
            ) : null}
            <Pressable
              style={[styles.btn, styles.btnPrimary, busy && styles.btnDisabled]}
              disabled={busy}
              onPress={props.onAccept}
            >
              <Text style={styles.btnPrimaryText}>{primaryLabel}</Text>
            </Pressable>
          </>
        ) : null}
      </View>
    </View>
  );
}

function makeStyles(colors: ColorPalette, accentHex: string, light: boolean) {
  return StyleSheet.create({
    card: {
      borderWidth: 1.5,
      borderRadius: 18,
      borderColor: light ? 'rgba(8, 125, 255, 0.28)' : 'rgba(110, 190, 255, 0.42)',
      backgroundColor: colors.card,
      marginBottom: 14,
      paddingTop: 14,
      paddingHorizontal: 14,
      paddingBottom: 14,
      overflow: 'hidden',
      position: 'relative',
      shadowColor: light ? '#087DFF' : '#4DB2FF',
      shadowOpacity: light ? 0.08 : 0.28,
      shadowRadius: light ? 8 : 12,
      shadowOffset: { width: 0, height: light ? 2 : 0 },
      elevation: light ? 2 : 5,
    },
    cardOverdue: {
      borderWidth: 1.5,
    },
    cardCompleted: {
      opacity: 0.78,
    },
    cardCancelled: {
      opacity: 0.72,
      backgroundColor: colors.card,
      borderWidth: 1.5,
    },
    cancelledMutedText: {
      color: colors.muted,
    },
    cancelledActions: {
      width: '100%',
      gap: 8,
    },
    cancelledBanner: {
      width: '100%',
      minHeight: 48,
      alignItems: 'center',
      justifyContent: 'center',
      paddingVertical: 12,
      paddingHorizontal: 12,
      borderRadius: 14,
      backgroundColor: 'rgba(239, 68, 68, 0.12)',
      borderWidth: 1.5,
      borderColor: 'rgba(239, 68, 68, 0.35)',
    },
    cancelledBannerText: {
      color: OVERDUE_RED,
      fontSize: 12,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.3,
    },
    cancelledDismissBtn: {
      width: '100%',
      minHeight: 48,
      alignItems: 'center',
      justifyContent: 'center',
      paddingVertical: 12,
      paddingHorizontal: 12,
      borderRadius: 14,
      backgroundColor: 'transparent',
      borderWidth: 1.5,
      borderColor: OVERDUE_RED,
    },
    cancelledDismissText: {
      color: OVERDUE_RED,
      fontSize: 12,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.3,
    },
    highlightRing: {
      position: 'absolute',
      left: 0,
      top: 0,
      right: 0,
      bottom: 0,
      borderRadius: 16,
      borderWidth: 2,
      borderColor: GREEN,
      zIndex: 5,
    },
    accentBar: {
      position: 'absolute',
      left: 0,
      top: 0,
      bottom: 0,
      width: 3,
    },
    header: {
      flexDirection: 'row',
      alignItems: 'flex-start',
      gap: 10,
      paddingLeft: 4,
    },
    headerText: {
      flex: 1,
      minWidth: 0,
      gap: 4,
    },
    badgeRow: {
      flexDirection: 'row',
      flexWrap: 'wrap',
      gap: 6,
      marginBottom: 2,
    },
    headerRight: {
      flexDirection: 'row',
      alignItems: 'flex-start',
      gap: 8,
      marginTop: 2,
      marginLeft: 4,
    },
    collapsedPriceCol: {
      alignItems: 'flex-start',
      gap: 1,
    },
    collapsedPrice: {
      color: colors.text,
      fontSize: 18,
      fontWeight: '800',
      letterSpacing: -0.3,
      textAlign: 'left',
      marginTop: 4,
    },
    collapsedCustomerPays: {
      color: colors.muted,
      fontSize: 12,
      fontWeight: '600',
      textAlign: 'right',
    },
    badge: {
      alignSelf: 'flex-start',
      flexDirection: 'row',
      alignItems: 'center',
      borderRadius: 999,
      paddingHorizontal: 10,
      paddingVertical: 4,
    },
    badgeDanger: {
      backgroundColor: 'rgba(239,68,68,0.18)',
    },
    badgeDangerText: {
      color: '#FCA5A5',
      fontSize: 10,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.35,
    },
    badgeSuccess: {
      backgroundColor: 'rgba(34,197,94,0.18)',
      borderWidth: 1,
      borderColor: 'rgba(34,197,94,0.45)',
    },
    badgeSuccessText: {
      color: '#86EFAC',
      fontSize: 10,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.35,
    },
    badgeActive: {
      backgroundColor: 'rgba(59,130,246,0.16)',
      borderWidth: 1,
      borderColor: 'rgba(59,130,246,0.4)',
    },
    badgeActiveText: {
      color: '#93C5FD',
      fontSize: 10,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.35,
    },
    badgeNeutral: {
      backgroundColor: 'rgba(148,163,184,0.16)',
    },
    badgeNeutralText: {
      color: colors.muted,
      fontSize: 10,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.35,
    },
    badgeTaxi: {
      backgroundColor: hexAlpha(accentHex, 0.14),
      borderWidth: 1,
      borderColor: hexAlpha(accentHex, 0.4),
    },
    badgeTaxiText: {
      color: accentHex,
      fontSize: 10,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.4,
    },
    badgeContract: {
      backgroundColor: 'rgba(168,85,247,0.16)',
      borderWidth: 1,
      borderColor: 'rgba(168,85,247,0.42)',
    },
    badgeContractText: {
      color: '#D8B4FE',
      fontSize: 10,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.4,
    },
    badgeMarketplace: {
      backgroundColor: 'rgba(245,158,11,0.16)',
      borderWidth: 1,
      borderColor: 'rgba(245,158,11,0.45)',
    },
    badgeMarketplaceText: {
      color: '#FBBF24',
      fontSize: 10,
      fontWeight: '800',
      textTransform: 'uppercase',
      letterSpacing: 0.4,
    },
    badgeNetwork: {
      backgroundColor: 'rgba(59,130,246,0.16)',
      borderWidth: 1,
      borderColor: 'rgba(59,130,246,0.45)',
    },
    badgeNetworkText: {
      color: '#93C5FD',
      fontSize: 10,
      fontWeight: '800',
      letterSpacing: 0.25,
    },
    title: {
      color: colors.text,
      fontSize: 17,
      fontWeight: '800',
      letterSpacing: -0.2,
    },
    meta: {
      color: colors.muted,
      fontSize: 14,
      fontWeight: '600',
    },
    metaProminent: {
      color: colors.text,
      fontSize: 18,
      fontWeight: '800',
      letterSpacing: -0.3,
      marginTop: 2,
    },
    collapsedRoute: {
      marginTop: 6,
      gap: 4,
    },
    collapsedStopRow: {
      flexDirection: 'row',
      alignItems: 'flex-start',
      gap: 8,
      minWidth: 0,
    },
    collapsedIconCol: {
      width: 18,
      alignItems: 'center',
      paddingTop: 2,
      minHeight: 18,
    },
    collapsedRail: {
      width: 2,
      height: 12,
      marginTop: 3,
      marginBottom: -6,
      borderRadius: 1,
      backgroundColor: 'rgba(142, 187, 255, 0.4)',
    },
    collapsedStopText: {
      flex: 1,
      minWidth: 0,
      gap: 1,
    },
    collapsedPlace: {
      color: colors.text,
      fontSize: 13,
      fontWeight: '800',
      lineHeight: 17,
      letterSpacing: -0.15,
    },
    collapsedAddr: {
      color: colors.muted,
      fontSize: 12,
      lineHeight: 15,
      fontWeight: '500',
    },
    collapsedRouteLine: {
      color: colors.muted,
      fontSize: 12,
      lineHeight: 16,
    },
    collapsedRating: {
      marginTop: 6,
      gap: 3,
    },
    collapsedStars: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 2,
    },
    collapsedRatingComment: {
      color: colors.muted,
      fontSize: 12,
      lineHeight: 16,
      fontStyle: 'italic',
    },
    expandedRating: {
      width: '100%',
      marginTop: 4,
      paddingVertical: 10,
      paddingHorizontal: 12,
      borderRadius: 12,
      backgroundColor: 'rgba(148,163,184,0.08)',
      gap: 6,
    },
    expandedRatingLabel: {
      color: colors.muted,
      fontSize: 12,
      fontWeight: '700',
      letterSpacing: 0.2,
    },
    expandedRatingComment: {
      color: colors.text,
      fontSize: 13,
      lineHeight: 18,
    },
    chevron: {
      width: 30,
      height: 30,
      borderRadius: 999,
      backgroundColor: 'rgba(148,163,184,0.1)',
      alignItems: 'center',
      justifyContent: 'center',
      marginTop: 2,
    },
    body: {
      marginTop: 14,
      paddingTop: 14,
      paddingLeft: 4,
      borderTopWidth: StyleSheet.hairlineWidth,
      borderTopColor: hexAlpha(accentHex, 0.35),
      gap: 16,
    },
    route: {
      position: 'relative',
    },
    routeRail: {
      position: 'absolute',
      left: 9,
      top: 22,
      bottom: 8,
      width: 2,
      borderRadius: 1,
      backgroundColor: 'rgba(142, 187, 255, 0.4)',
    },
    routeStop: {
      paddingBottom: 14,
    },
    routeStopFirst: {},
    routeStopLast: {
      paddingBottom: 0,
    },
    routeHead: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 10,
      marginBottom: 4,
    },
    dotOuter: {
      width: 20,
      height: 20,
      borderRadius: 999,
      alignItems: 'center',
      justifyContent: 'center',
      zIndex: 1,
      backgroundColor: colors.card,
    },
    routeLabel: {
      color: colors.muted,
      fontSize: 12,
      fontWeight: '600',
      letterSpacing: 0.2,
    },
    routeAddress: {
      paddingLeft: 30,
    },
    routePlace: {
      color: colors.text,
      fontSize: 16,
      fontWeight: '800',
      lineHeight: 20,
      letterSpacing: -0.2,
      marginBottom: 1,
    },
    routeMain: {
      color: colors.text,
      fontSize: 16,
      fontWeight: '800',
      lineHeight: 20,
      letterSpacing: -0.2,
    },
    routeMainMuted: {
      color: colors.muted,
      fontSize: 14,
      fontWeight: '600',
      lineHeight: 18,
    },
    routeSub: {
      color: colors.muted,
      fontSize: 12,
      marginTop: 1,
      lineHeight: 15,
    },
    contactCard: {
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-between',
      gap: 12,
      paddingVertical: 12,
      paddingHorizontal: 12,
      borderRadius: 14,
      backgroundColor: 'rgba(148,163,184,0.06)',
      borderWidth: StyleSheet.hairlineWidth,
      borderColor: hexAlpha(accentHex, 0.35),
    },
    contactLeft: {
      flex: 1,
      minWidth: 0,
      gap: 5,
    },
    contactName: {
      color: colors.text,
      fontSize: 16,
      fontWeight: '800',
      lineHeight: 21,
      letterSpacing: -0.2,
    },
    callBtn: {
      flexDirection: 'row',
      alignItems: 'center',
      alignSelf: 'flex-start',
      gap: 6,
      marginTop: 2,
      paddingHorizontal: 12,
      paddingVertical: 6,
      borderRadius: 10,
      backgroundColor: colors.primary,
    },
    callBtnText: {
      color: '#FFFFFF',
      fontSize: 13,
      fontWeight: '700',
    },
    priceBlock: {
      alignItems: 'flex-start',
      gap: 1,
    },
    contactCardAmountOnly: {
      justifyContent: 'center',
    },
    priceBlockEnd: {
      marginLeft: 'auto',
    },
    priceBlockCenter: {
      alignItems: 'center',
    },
    priceLabel: {
      color: colors.muted,
      fontSize: 10,
      fontWeight: '600',
      textTransform: 'uppercase',
      letterSpacing: 0.5,
    },
    price: {
      color: colors.text,
      fontSize: 22,
      fontWeight: '800',
      letterSpacing: -0.4,
    },
    priceCustomerPays: {
      color: colors.muted,
      fontSize: 13,
      fontWeight: '600',
      marginTop: 1,
    },
    feeBox: {
      borderRadius: 14,
      borderWidth: StyleSheet.hairlineWidth,
      borderColor: hexAlpha(accentHex, 0.35),
      paddingHorizontal: 12,
      paddingVertical: 10,
      gap: 8,
    },
    feeRow: {
      flexDirection: 'row',
      alignItems: 'baseline',
      justifyContent: 'space-between',
      gap: 12,
    },
    feeLabel: {
      color: colors.muted,
      fontSize: 13,
      fontWeight: '500',
      flex: 1,
    },
    feeValue: {
      color: colors.text,
      fontSize: 13,
      fontWeight: '700',
      textAlign: 'right',
    },
    feePct: {
      color: colors.muted,
      fontWeight: '500',
    },
    stats: {
      borderRadius: 14,
      borderWidth: StyleSheet.hairlineWidth,
      borderColor: hexAlpha(accentHex, 0.35),
      backgroundColor: 'rgba(148,163,184,0.05)',
      paddingHorizontal: 10,
      paddingVertical: 12,
    },
    metricsRow: {
      flexDirection: 'row',
      alignItems: 'stretch',
    },
    metric: {
      flex: 1,
      alignItems: 'center',
      gap: 3,
      paddingVertical: 2,
    },
    metricValue: {
      color: colors.text,
      fontSize: 15,
      fontWeight: '800',
      letterSpacing: -0.2,
    },
    metricLabel: {
      color: colors.muted,
      fontSize: 11,
      fontWeight: '500',
    },
    metricDivider: {
      width: StyleSheet.hairlineWidth,
      backgroundColor: hexAlpha(accentHex, 0.35),
      marginVertical: 4,
    },
    baggageBlock: {
      gap: 8,
    },
    baggageBlockSpaced: {
      marginTop: 12,
      paddingTop: 12,
      borderTopWidth: StyleSheet.hairlineWidth,
      borderTopColor: hexAlpha(accentHex, 0.35),
    },
    baggageHeading: {
      color: colors.muted,
      fontSize: 10,
      fontWeight: '700',
      textTransform: 'uppercase',
      letterSpacing: 0.6,
    },
    baggageChips: {
      flexDirection: 'row',
      flexWrap: 'wrap',
      gap: 6,
    },
    baggageChip: {
      borderRadius: 999,
      paddingHorizontal: 10,
      paddingVertical: 5,
      backgroundColor: 'rgba(148,163,184,0.12)',
      borderWidth: StyleSheet.hairlineWidth,
      borderColor: hexAlpha(accentHex, 0.35),
    },
    baggageChipText: {
      color: colors.text,
      fontSize: 12,
      fontWeight: '700',
    },
    actions: {
      flexDirection: 'row',
      flexWrap: 'wrap',
      gap: 8,
      marginTop: 14,
      paddingLeft: 4,
    },
    actionsCollapsed: {
      marginTop: 14,
      paddingTop: 14,
      borderTopWidth: StyleSheet.hairlineWidth,
      borderTopColor: hexAlpha(accentHex, 0.35),
    },
    activeBanner: {
      width: '100%',
      flexDirection: 'row',
      alignItems: 'center',
      gap: 10,
      borderRadius: 12,
      borderWidth: 1,
      borderColor: 'rgba(34,197,94,0.4)',
      backgroundColor: 'rgba(34,197,94,0.12)',
      paddingHorizontal: 12,
      paddingVertical: 10,
    },
    activeBannerDot: {
      width: 8,
      height: 8,
      borderRadius: 4,
      backgroundColor: GREEN,
    },
    activeBannerCopy: {
      flex: 1,
      minWidth: 0,
      gap: 1,
    },
    activeBannerTitle: {
      color: GREEN,
      fontSize: 13,
      fontWeight: '800',
    },
    activeBannerText: {
      color: colors.text,
      fontSize: 12,
      fontWeight: '500',
      opacity: 0.85,
    },
    doneBanner: {
      width: '100%',
      flexDirection: 'row',
      alignItems: 'center',
      gap: 10,
      borderRadius: 12,
      borderWidth: 1,
      borderColor: 'rgba(148,163,184,0.4)',
      backgroundColor: 'rgba(148,163,184,0.12)',
      paddingHorizontal: 12,
      paddingVertical: 10,
    },
    doneBannerDot: {
      width: 8,
      height: 8,
      borderRadius: 4,
      backgroundColor: colors.muted,
    },
    doneBannerTitle: {
      color: colors.muted,
      fontSize: 13,
      fontWeight: '800',
    },
    btn: {
      flexGrow: 1,
      flexShrink: 1,
      flexBasis: '46%',
      minHeight: 48,
      borderRadius: 14,
      alignItems: 'center',
      justifyContent: 'center',
      paddingHorizontal: 12,
      paddingVertical: 12,
    },
    btnFull: {
      flexBasis: '100%',
      flexGrow: 1,
      minWidth: '100%',
    },
    startActionWrap: {
      width: '100%',
      gap: 6,
    },
    startBlockedHint: {
      color: colors.muted,
      fontSize: 12,
      fontWeight: '500',
      textAlign: 'center',
      paddingHorizontal: 4,
    },
    btnPrimaryTextMuted: {
      opacity: 0.65,
    },
    btnInner: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 6,
    },
    btnDisabled: {
      opacity: 0.55,
    },
    btnGhost: {
      borderWidth: 1.5,
      borderColor: accentHex,
      backgroundColor: 'transparent',
    },
    btnGhostText: {
      color: colors.text,
      fontWeight: '800',
      fontSize: 12,
      textTransform: 'uppercase',
      letterSpacing: 0.3,
      textAlign: 'center',
    },
    btnChatAttention: {
      borderWidth: 1.5,
      borderColor: '#0F84FF',
      backgroundColor: '#0F84FF',
    },
    btnChatAttentionText: {
      color: '#FFFFFF',
      fontWeight: '800',
      fontSize: 12,
      textTransform: 'uppercase',
      letterSpacing: 0.3,
      textAlign: 'center',
    },
    chatDot: {
      width: 8,
      height: 8,
      borderRadius: 4,
      backgroundColor: '#FF8A00',
      marginLeft: 2,
    },
    btnPrimary: {
      backgroundColor: accentHex,
    },
    btnPrimaryText: {
      color: '#fff',
      fontWeight: '800',
      fontSize: 12,
      lineHeight: 16,
      textTransform: 'uppercase',
      letterSpacing: 0.2,
      textAlign: 'center',
      flexShrink: 1,
    },
  });
}
