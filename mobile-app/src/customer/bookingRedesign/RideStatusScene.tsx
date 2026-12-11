import React, { useEffect, useRef, useState } from 'react';
import {
  AccessibilityInfo,
  Animated,
  Easing,
  Image,
  StyleSheet,
  View,
} from 'react-native';

export type RideSceneId =
  | 'boeking-bevestigd'
  | 'chauffeur-toegewezen'
  | 'chauffeur-onderweg'
  | 'aankomst'
  | 'bestemming';

/** Logische maat (px), iets kleiner dan de bron zodat de tekst erover blijft lopen. */
const sceneBox: Record<RideSceneId, { width: number; height: number }> = {
  'boeking-bevestigd': { width: 139, height: 68 },
  'chauffeur-toegewezen': { width: 131, height: 68 },
  'chauffeur-onderweg': { width: 242, height: 68 },
  aankomst: { width: 146, height: 68 },
  bestemming: { width: 252, height: 68 },
};

/** Zacht genoeg dat de titel en “Aankomst over” leesbaar blijven. */
const scenePresence = 0.42;

const rideStatusScenes = {
  dark: {
    'boeking-bevestigd': require('../../../assets/nexa-booking/ride-status/dark/boeking-bevestigd.webp'),
    'chauffeur-toegewezen': require('../../../assets/nexa-booking/ride-status/dark/chauffeur-toegewezen.webp'),
    'chauffeur-onderweg': require('../../../assets/nexa-booking/ride-status/dark/chauffeur-onderweg.webp'),
    aankomst: require('../../../assets/nexa-booking/ride-status/dark/aankomst.webp'),
    bestemming: require('../../../assets/nexa-booking/ride-status/dark/bestemming.webp'),
  },
  light: {
    'boeking-bevestigd': require('../../../assets/nexa-booking/ride-status/light/boeking-bevestigd.webp'),
    'chauffeur-toegewezen': require('../../../assets/nexa-booking/ride-status/light/chauffeur-toegewezen.webp'),
    'chauffeur-onderweg': require('../../../assets/nexa-booking/ride-status/light/chauffeur-onderweg.webp'),
    aankomst: require('../../../assets/nexa-booking/ride-status/light/aankomst.webp'),
    bestemming: require('../../../assets/nexa-booking/ride-status/light/bestemming.webp'),
  },
} as const;

export function rideSceneForStatus(input: {
  driverAssigned: boolean;
  driverComing: boolean;
  tripStarted: boolean;
  etaMinutes?: number | null;
  etaLabel?: string | null;
  completed?: boolean;
  /** Geaccepteerde rit waarvan de titel “Chauffeur onderweg” is. */
  accepted?: boolean;
}): RideSceneId {
  if (input.completed || input.tripStarted) return 'bestemming';
  // Zelfde moment als de titel: “Chauffeur onderweg” blijft dat plaatje, ook bij “Aankomst over ± 1 min”.
  if (input.driverComing || input.accepted) return 'chauffeur-onderweg';
  if (input.driverAssigned) return 'chauffeur-toegewezen';
  return 'boeking-bevestigd';
}

/** Decoratieve statusscène op het ingeklapte kaartblok. Wisselt met een crossfade. */
export function RideStatusScene({
  scene,
  light,
}: {
  scene: RideSceneId;
  light: boolean;
}) {
  const incoming = useRef(new Animated.Value(1)).current;
  const outgoing = useRef(new Animated.Value(0)).current;
  const currentRef = useRef(scene);
  const reduceRef = useRef(false);
  const [current, setCurrent] = useState(scene);
  const [previous, setPrevious] = useState<RideSceneId | null>(null);

  useEffect(() => {
    let alive = true;
    AccessibilityInfo.isReduceMotionEnabled()
      .then((on) => {
        if (alive) reduceRef.current = on;
      })
      .catch(() => undefined);
    return () => {
      alive = false;
    };
  }, []);

  useEffect(() => {
    if (scene === currentRef.current) return;
    const from = currentRef.current;
    currentRef.current = scene;
    if (reduceRef.current) {
      setPrevious(null);
      setCurrent(scene);
      return;
    }
    setPrevious(from);
    setCurrent(scene);
    incoming.setValue(0);
    outgoing.setValue(1);
    Animated.parallel([
      Animated.timing(outgoing, {
        toValue: 0,
        duration: 780,
        easing: Easing.inOut(Easing.cubic),
        useNativeDriver: true,
      }),
      Animated.timing(incoming, {
        toValue: 1,
        duration: 780,
        easing: Easing.inOut(Easing.cubic),
        useNativeDriver: true,
      }),
    ]).start(({ finished }) => {
      if (finished) setPrevious(null);
    });
  }, [incoming, outgoing, scene]);

  const mode = light ? 'light' : 'dark';
  const source = (id: RideSceneId) => rideStatusScenes[mode][id];
  const frame = (id: RideSceneId) => [styles.art, sceneBox[id]];

  return (
    <View
      pointerEvents="none"
      accessibilityElementsHidden
      importantForAccessibility="no-hide-descendants"
      style={styles.stage}
    >
      {previous ? (
        <Animated.View style={[frame(previous), { opacity: outgoing }]}>
          <Image source={source(previous)} resizeMode="contain" style={styles.picture} />
        </Animated.View>
      ) : null}
      <Animated.View style={[frame(current), previous ? { opacity: incoming } : null]}>
        <Image source={source(current)} resizeMode="contain" style={styles.picture} />
      </Animated.View>
    </View>
  );
}

const styles = StyleSheet.create({
  stage: {
    ...StyleSheet.absoluteFill,
    alignItems: 'flex-end',
  },
  art: {
    position: 'absolute',
    right: -18,
    bottom: 0,
  },
  picture: {
    width: '100%',
    height: '100%',
    opacity: scenePresence,
  },
});
