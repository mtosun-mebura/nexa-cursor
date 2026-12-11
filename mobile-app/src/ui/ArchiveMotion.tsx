import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  AccessibilityInfo,
  Animated,
  Easing,
  StyleProp,
  LayoutChangeEvent,
  StyleSheet,
  View,
  ViewStyle,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useThemeColors } from '../theme/ThemeContext';

export type ArchiveMotionMode =
  | 'idle'
  | 'archive-out'
  | 'restore-out'
  | 'delete-out'
  | 'crumble-out';

type Props = {
  children: React.ReactNode;
  mode?: ArchiveMotionMode;
  accentColor?: string;
  style?: StyleProp<ViewStyle>;
  onFinished?: () => void;
};

const CRUMBLE_MS = 2000;
/** Ruimte onder de kaart zodat afbrekende stukjes kunnen vallen zonder de lijst op te duwen. */
const CRUMBLE_FALL = 28;

type Chip = {
  left: number;
  width: number;
  height: number;
  /** 0 = onderkant van het blok, 1 = bovenkant. */
  band: number;
  drift: number;
  rot: number;
  drop: number;
  /** Deel van het stukje dat op de kaart ligt; de rest hangt onder de rand. */
  cover: number;
  color: string;
  fall: Animated.Value;
  fade: Animated.Value;
  spin: Animated.Value;
};

function parseHex(hex: string): [number, number, number] | null {
  const raw = hex.trim().replace('#', '');
  if (raw.length !== 6) return null;
  const n = Number.parseInt(raw, 16);
  if (Number.isNaN(n)) return null;
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

function mixHex(from: string, to: string, t: number): string {
  const a = parseHex(from);
  const b = parseHex(to);
  if (!a || !b) return from;
  const c = a.map((v, i) => Math.round(v + (b[i] - v) * t));
  return `#${c.map((n) => n.toString(16).padStart(2, '0')).join('')}`;
}

/** Stukjes in de kleur van de kaart zelf, lichte rand en iets donkerder breukvlak. */
function chipColors(card: string): string[] {
  return [
    card,
    mixHex(card, '#E2E8F0', 0.32),
    mixHex(card, '#0F172A', 0.16),
    mixHex(card, '#64748B', 0.22),
  ];
}

function makeChips(fullH: number, card: string): Chip[] {
  const colors = chipColors(card);
  const rows = Math.max(14, Math.min(26, Math.round(fullH / 8)));
  const slice = fullH / rows;
  const chips: Chip[] = [];
  let n = 0;
  for (let row = 0; row < rows; row += 1) {
    const count = 5 + (row % 3);
    const weights: number[] = [];
    for (let i = 0; i < count; i += 1) {
      weights.push(6 + ((row * 5 + i * 7) % 6));
    }
    const sum = weights.reduce((a, b) => a + b, 0);
    let x = 0;
    for (let i = 0; i < count; i += 1) {
      const gap = i === count - 1 ? 0 : 1.15;
      const width = Math.max(4.2, (weights[i] / sum) * 100 - gap);
      const band = Math.min(0.985, (row + ((i + (row % 2)) % 3) * 0.1) / rows);
      const height = Math.max(4, Math.min(10, slice * (0.5 + ((row + i) % 4) * 0.14)));
      chips.push({
        left: x,
        width,
        height,
        band,
        drift: (i % 2 === 0 ? -1 : 1) * (3 + ((row + i) % 4) * 2),
        rot: (i % 2 === 0 ? -1 : 1) * (6 + ((row + i) % 3) * 4),
        drop: Math.min(CRUMBLE_FALL - 2, 8 + height * 0.9),
        cover: 0.55 + ((row * 2 + i) % 4) * 0.1,
        color: colors[n % colors.length],
        fall: new Animated.Value(0),
        fade: new Animated.Value(0),
        spin: new Animated.Value(0),
      });
      x += width + gap;
      n += 1;
    }
  }
  return chips;
}

/**
 * Het blok brokkelt van de onderkant naar boven af: de onderrand breekt in
 * kaartkleurige stukjes, het restant krimpt mee, tot er niets over is (~2s).
 */
function CrumbleAway({
  children,
  style,
  onFinished,
}: {
  children: React.ReactNode;
  style?: StyleProp<ViewStyle>;
  onFinished?: () => void;
}) {
  const colors = useThemeColors();
  const clip = useRef(new Animated.Value(1)).current;
  const [fullH, setFullH] = useState(0);
  /** Zichtbare kaart, zonder margin onder het blok. */
  const [faceH, setFaceH] = useState(0);
  const started = useRef(false);
  const finishedRef = useRef(false);
  const onFinishedRef = useRef(onFinished);
  onFinishedRef.current = onFinished;
  const cardColorRef = useRef(colors.card);
  cardColorRef.current = colors.card;

  const blockH = faceH > 0 ? faceH : 0;
  const chips = useMemo(
    () => (blockH > 0 ? makeChips(blockH, cardColorRef.current) : []),
    [blockH]
  );

  const measuredChild = React.isValidElement(children)
    ? React.cloneElement(children as React.ReactElement<{ onLayout?: (event: LayoutChangeEvent) => void }>, {
        onLayout: (event: LayoutChangeEvent) => {
          const next = event.nativeEvent.layout.height;
          if (next > 0) setFaceH((prev) => (prev > 0 ? prev : next));
          (children as React.ReactElement<{ onLayout?: (event: LayoutChangeEvent) => void }>).props.onLayout?.(
            event
          );
        },
      })
    : children;

  const finish = () => {
    if (finishedRef.current) return;
    finishedRef.current = true;
    onFinishedRef.current?.();
  };

  // Vangnet: als meten of animeren nooit afrondt, blijft de kaart niet eeuwig hangen.
  useEffect(() => {
    const id = setTimeout(finish, CRUMBLE_MS + 2500);
    return () => clearTimeout(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    if (!fullH || faceH > 0) return;
    const id = setTimeout(() => {
      setFaceH((prev) => (prev > 0 ? prev : fullH));
    }, 48);
    return () => clearTimeout(id);
  }, [fullH, faceH]);

  useEffect(() => {
    if (!fullH || chips.length === 0 || started.current) return;
    let cancelled = false;
    AccessibilityInfo.isReduceMotionEnabled()
      .then((value) => {
        if (cancelled || started.current) return;
        started.current = true;
        if (value) {
          finish();
          return;
        }
        Animated.timing(clip, {
          toValue: 0,
          duration: CRUMBLE_MS,
          easing: Easing.linear,
          useNativeDriver: false,
        }).start(({ finished }) => {
          if (finished) finish();
        });
        chips.forEach((chip) => {
          const spawn = chip.band * CRUMBLE_MS;
          const fallMs = 300;
          Animated.parallel([
            Animated.sequence([
              Animated.delay(spawn),
              Animated.timing(chip.fade, {
                toValue: 1,
                duration: 20,
                useNativeDriver: true,
              }),
              Animated.timing(chip.fade, {
                toValue: 0,
                duration: fallMs - 30,
                useNativeDriver: true,
              }),
            ]),
            Animated.sequence([
              Animated.delay(spawn),
              Animated.timing(chip.fall, {
                toValue: 1,
                duration: fallMs,
                easing: Easing.in(Easing.quad),
                useNativeDriver: true,
              }),
            ]),
            Animated.sequence([
              Animated.delay(spawn),
              Animated.timing(chip.spin, {
                toValue: 1,
                duration: fallMs,
                easing: Easing.out(Easing.quad),
                useNativeDriver: true,
              }),
            ]),
          ]).start();
        });
      })
      .catch(() => {
        if (cancelled || started.current) return;
        started.current = true;
        finish();
      });
    return () => {
      cancelled = true;
    };
  }, [clip, chips, fullH]);

  const height = clip.interpolate({
    inputRange: [0, 1],
    outputRange: [0, Math.max(blockH || fullH, 1)],
  });

  return (
    <View style={style}>
      <View
        style={
          fullH > 0
            ? { height: fullH + CRUMBLE_FALL, marginBottom: -CRUMBLE_FALL, overflow: 'hidden' }
            : undefined
        }
        onLayout={(event) => {
          if (fullH > 0) return;
          const next = event.nativeEvent.layout.height;
          if (next > 0) setFullH(next);
        }}
      >
        <Animated.View style={{ height: fullH ? height : undefined, overflow: 'hidden' }}>
          {measuredChild}
        </Animated.View>
        {blockH > 0
          ? chips.map((chip, index) => (
              <Animated.View
                key={index}
                pointerEvents="none"
                style={{
                  position: 'absolute',
                  left: `${chip.left}%`,
                  width: `${chip.width}%`,
                  height: chip.height,
                  top: blockH * (1 - chip.band) - chip.height * chip.cover,
                  borderRadius: 1,
                  backgroundColor: chip.color,
                  opacity: chip.fade,
                  transform: [
                    {
                      translateY: chip.fall.interpolate({
                        inputRange: [0, 1],
                        outputRange: [0, chip.drop],
                      }),
                    },
                    { translateX: chip.drift },
                    {
                      rotate: chip.spin.interpolate({
                        inputRange: [0, 1],
                        outputRange: ['0deg', `${chip.rot}deg`],
                      }),
                    },
                  ],
                }}
              />
            ))
          : null}
      </View>
    </View>
  );
}

/**
 * Ritkaart-animatie: archiveren (pakketje weg), terugzetten (terug naar ritten),
 * verwijderen (oplossen), of afbrokkelen van onder naar boven.
 */
export function ArchiveMotion({
  children,
  mode = 'idle',
  accentColor = '#2563EB',
  style,
  onFinished,
}: Props) {
  const opacity = useRef(new Animated.Value(1)).current;
  const translateY = useRef(new Animated.Value(0)).current;
  const translateX = useRef(new Animated.Value(0)).current;
  const scale = useRef(new Animated.Value(1)).current;
  const rotate = useRef(new Animated.Value(0)).current;
  const badgeOpacity = useRef(new Animated.Value(0)).current;
  const reduceMotion = useRef(false);
  const finishedRef = useRef(false);

  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled()
      .then((v) => {
        reduceMotion.current = !!v;
      })
      .catch(() => undefined);
  }, []);

  useEffect(() => {
    finishedRef.current = false;
    if (mode === 'crumble-out') {
      return;
    }

    if (mode === 'idle') {
      opacity.setValue(1);
      translateY.setValue(0);
      translateX.setValue(0);
      scale.setValue(1);
      rotate.setValue(0);
      badgeOpacity.setValue(0);
      return;
    }

    const done = () => {
      if (finishedRef.current) return;
      finishedRef.current = true;
      onFinished?.();
    };

    if (reduceMotion.current) {
      done();
      return;
    }

    if (mode === 'archive-out') {
      // Langer + verder weg + kleiner: voelt als “pakketje naar archief”.
      const duration = 820;
      badgeOpacity.setValue(1);
      Animated.parallel([
        Animated.timing(opacity, {
          toValue: 0,
          duration,
          easing: Easing.in(Easing.cubic),
          useNativeDriver: true,
        }),
        Animated.timing(translateY, {
          toValue: -148,
          duration,
          easing: Easing.in(Easing.cubic),
          useNativeDriver: true,
        }),
        Animated.timing(translateX, {
          toValue: 120,
          duration,
          easing: Easing.in(Easing.cubic),
          useNativeDriver: true,
        }),
        Animated.timing(scale, {
          toValue: 0.38,
          duration,
          easing: Easing.in(Easing.cubic),
          useNativeDriver: true,
        }),
        Animated.timing(rotate, {
          toValue: 1,
          duration,
          easing: Easing.in(Easing.cubic),
          useNativeDriver: true,
        }),
        Animated.sequence([
          Animated.timing(badgeOpacity, {
            toValue: 1,
            duration: 120,
            useNativeDriver: true,
          }),
          Animated.timing(badgeOpacity, {
            toValue: 0,
            duration: 420,
            delay: 140,
            useNativeDriver: true,
          }),
        ]),
      ]).start(({ finished }) => {
        if (finished) done();
      });
      return;
    }

    if (mode === 'restore-out') {
      // 1) Iets kleiner + naar achteren  →  2) naar links verdwijnen.
      badgeOpacity.setValue(1);
      Animated.sequence([
        Animated.parallel([
          Animated.timing(scale, {
            toValue: 0.82,
            duration: 320,
            easing: Easing.out(Easing.cubic),
            useNativeDriver: true,
          }),
          Animated.timing(translateY, {
            toValue: 18,
            duration: 320,
            easing: Easing.out(Easing.cubic),
            useNativeDriver: true,
          }),
          Animated.timing(opacity, {
            toValue: 0.88,
            duration: 320,
            easing: Easing.out(Easing.quad),
            useNativeDriver: true,
          }),
          Animated.timing(badgeOpacity, {
            toValue: 1,
            duration: 160,
            useNativeDriver: true,
          }),
        ]),
        Animated.parallel([
          Animated.timing(translateX, {
            toValue: -140,
            duration: 480,
            easing: Easing.in(Easing.cubic),
            useNativeDriver: true,
          }),
          Animated.timing(opacity, {
            toValue: 0,
            duration: 480,
            easing: Easing.in(Easing.quad),
            useNativeDriver: true,
          }),
          Animated.timing(scale, {
            toValue: 0.72,
            duration: 480,
            easing: Easing.in(Easing.cubic),
            useNativeDriver: true,
          }),
          Animated.timing(badgeOpacity, {
            toValue: 0,
            duration: 280,
            useNativeDriver: true,
          }),
        ]),
      ]).start(({ finished }) => {
        if (finished) done();
      });
      return;
    }

    // delete-out: oplossen tot volledig weg (geen snelle slide).
    const dissolveMs = 720;
    Animated.parallel([
      Animated.timing(opacity, {
        toValue: 0,
        duration: dissolveMs,
        easing: Easing.out(Easing.quad),
        useNativeDriver: true,
      }),
      Animated.timing(scale, {
        toValue: 0.02,
        duration: dissolveMs,
        easing: Easing.in(Easing.cubic),
        useNativeDriver: true,
      }),
      Animated.timing(translateY, {
        toValue: 0,
        duration: dissolveMs,
        useNativeDriver: true,
      }),
      Animated.timing(translateX, {
        toValue: 0,
        duration: dissolveMs,
        useNativeDriver: true,
      }),
    ]).start(({ finished }) => {
      if (finished) done();
    });
  }, [mode, onFinished, opacity, translateY, translateX, scale, rotate, badgeOpacity]);

  const spin = rotate.interpolate({
    inputRange: [0, 1],
    outputRange: ['0deg', '-18deg'],
  });

  if (mode === 'crumble-out') {
    return (
      <CrumbleAway style={style} onFinished={onFinished}>
        {children}
      </CrumbleAway>
    );
  }

  return (
    <Animated.View
      style={[
        style,
        {
          opacity,
          transform: [{ translateX }, { translateY }, { scale }, { rotate: spin }],
        },
      ]}
    >
      {mode === 'archive-out' ? (
        <Animated.View pointerEvents="none" style={[styles.badge, { opacity: badgeOpacity }]}>
          <View style={[styles.badgePill, { borderColor: accentColor }]}>
            <Ionicons name="archive-outline" size={18} color={accentColor} />
          </View>
        </Animated.View>
      ) : null}
      {mode === 'restore-out' ? (
        <Animated.View pointerEvents="none" style={[styles.badge, { opacity: badgeOpacity }]}>
          <View style={[styles.badgePill, { borderColor: accentColor }]}>
            <Ionicons name="arrow-undo-outline" size={18} color={accentColor} />
          </View>
        </Animated.View>
      ) : null}
      {children}
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  badge: {
    position: 'absolute',
    top: 10,
    right: 14,
    zIndex: 4,
  },
  badgePill: {
    width: 34,
    height: 34,
    borderRadius: 17,
    borderWidth: 1.5,
    backgroundColor: 'rgba(15,23,42,0.72)',
    alignItems: 'center',
    justifyContent: 'center',
  },
});
