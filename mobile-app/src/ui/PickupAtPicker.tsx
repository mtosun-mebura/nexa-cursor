import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { dateLocale, t, useI18n } from '../i18n';
import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { ColorPalette } from '../config';
import { defaultPickupDate, formatOverMinutesLabel, formatPickupAtLabel } from '../geo/route';
import {
  nexaBookingTheme as nexaTheme,
  nexaSurfaceMuted,
  nexaSurfaceText,
} from '../customer/bookingRedesign/theme';
import { NexaGlowCard } from '../customer/bookingRedesign/NexaGlowCard';
import { useTheme } from '../theme/ThemeContext';
import { AppModal } from './AppModal';

const TIME_ITEM_H = 48;
/** Exact 5 rijen: randuren/minuten blijven volledig zichtbaar (geen half-afsnijden). */
const TIME_VIEWPORT_H = TIME_ITEM_H * 5;
/** Padding zodat eerste/laatste items in het midden van de kolom kunnen staan. */
const TIME_PAD = TIME_ITEM_H * 2;

const QUICK_PRESETS: { minutes: number; label: string }[] = [
  { minutes: 10, label: t("Over 10 min") },
  { minutes: 30, label: t("Over een half uur") },
  { minutes: 60, label: t("Over 1 uur") },
];

function startOfDay(d: Date) {
  return new Date(d.getFullYear(), d.getMonth(), d.getDate());
}

function clampToFuture(d: Date): Date {
  const min = defaultPickupDate(5);
  return d.getTime() < min.getTime() ? min : d;
}

function pickupTriggerLabel(value: Date, nowMs: number): string {
  const absolute = formatPickupAtLabel(value);
  const mins = Math.round((value.getTime() - nowMs) / 60_000);
  if (mins < 0 || mins > 120) return absolute;
  return `${formatOverMinutesLabel(value, nowMs)} · ${absolute}`;
}

function snapMinutes(m: number) {
  return Math.min(55, Math.round(m / 5) * 5);
}

function sameMinute(a: Date, b: Date): boolean {
  return (
    a.getFullYear() === b.getFullYear() &&
    a.getMonth() === b.getMonth() &&
    a.getDate() === b.getDate() &&
    a.getHours() === b.getHours() &&
    snapMinutes(a.getMinutes()) === snapMinutes(b.getMinutes())
  );
}

export function PickupAtField({
  value,
  onChange,
  error,
  embedded = false,
  variant = 'default',
  onTimingChange,
}: {
  value: Date;
  onChange: (next: Date) => void;
  error?: string | null;
  /** Zonder eigen Modal — voor gebruik binnen een andere AppModal (iOS stapelt niet). */
  embedded?: boolean;
  /** `nexa` = Nu/Later segment volgens app-design-map 04_controleer_rit. */
  variant?: 'default' | 'nexa';
  /** Nu of een gekozen moment, zodat de samenvatting dezelfde keuze toont. */
  onTimingChange?: (mode: 'now' | 'later') => void;
}) {
  const { colors, colorScheme } = useTheme();
  const light = colorScheme === 'light';
  const { locale } = useI18n();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState(value);
  const [nowTick, setNowTick] = useState(() => Date.now());
  const [nexaMode, setNexaMode] = useState<'now' | 'later'>(() => {
    const mins = Math.round((value.getTime() - Date.now()) / 60_000);
    return mins >= 0 && mins <= 20 ? 'now' : 'later';
  });
  const hourScrollRef = useRef<ScrollView>(null);
  const minuteScrollRef = useRef<ScrollView>(null);
  const dayScrollRef = useRef<ScrollView>(null);
  const isNowMode = variant === 'nexa' ? nexaMode === 'now' : false;

  useEffect(() => {
    const id = setInterval(() => setNowTick(Date.now()), 15_000);
    return () => clearInterval(id);
  }, []);

  const quickOptions = useMemo(
    () =>
      QUICK_PRESETS.map((p) => ({
        ...p,
        at: defaultPickupDate(p.minutes),
      })),
    [open, nowTick]
  );
  const selectedQuick = quickOptions.find((p) => sameMinute(draft, p.at)) ?? null;

  function scrollToDraft(d: Date, animated = false) {
    const hour = d.getHours();
    const minuteIndex = snapMinutes(d.getMinutes()) / 5;
    const dayIndex = Math.max(
      0,
      Math.round((startOfDay(d).getTime() - startOfDay(new Date()).getTime()) / 86_400_000)
    );
    const go = () => {
      hourScrollRef.current?.scrollTo({ y: hour * TIME_ITEM_H, animated });
      minuteScrollRef.current?.scrollTo({ y: minuteIndex * TIME_ITEM_H, animated });
      dayScrollRef.current?.scrollTo({ x: Math.max(0, dayIndex * 84 - 24), animated });
    };
    requestAnimationFrame(go);
    setTimeout(go, 40);
    setTimeout(go, 120);
  }

  useEffect(() => {
    if (!open) return;
    const next = clampToFuture(value);
    setDraft(next);
    scrollToDraft(next, false);
  }, [open, value]);

  const days = useMemo(() => {
    const today = startOfDay(new Date());
    return Array.from({ length: 14 }, (_, i) => {
      const day = new Date(today);
      day.setDate(today.getDate() + i);
      const label =
        i === 0 ? t("Vandaag") : i === 1 ? t("Morgen") : day.toLocaleDateString(dateLocale(), { weekday: 'short' });
      const month = day.toLocaleDateString(dateLocale(), { month: 'short' });
      return {
        day,
        label,
        month,
        key: `${day.getFullYear()}-${day.getMonth()}-${day.getDate()}`,
      };
    });
  }, [open, locale]);

  const selectedDayKey = `${draft.getFullYear()}-${draft.getMonth()}-${draft.getDate()}`;
  const hours = Array.from({ length: 24 }, (_, h) => h);
  const minutes = Array.from({ length: 12 }, (_, i) => i * 5);

  function pickDay(day: Date) {
    const next = clampToFuture(
      new Date(day.getFullYear(), day.getMonth(), day.getDate(), draft.getHours(), draft.getMinutes(), 0, 0)
    );
    setDraft(next);
    scrollToDraft(next, true);
  }

  function pickQuick(minutes: number) {
    const next = defaultPickupDate(minutes);
    setDraft(next);
    scrollToDraft(next, true);
  }

  function confirm() {
    onChange(clampToFuture(draft));
    if (variant === 'nexa') {
      setNexaMode('later');
      onTimingChange?.('later');
    }
    setOpen(false);
  }

  const sheet = (
    <>
      <Text style={styles.sheetTitle}>{t("Ophaalmoment")}</Text>

      <View style={styles.quickRow}>
        {quickOptions.map((p) => {
          const active = selectedQuick?.minutes === p.minutes;
          return (
            <Pressable
              key={p.minutes}
              onPress={() => pickQuick(p.minutes)}
              style={[styles.quickChip, active && styles.quickChipActive]}
              accessibilityRole="button"
              accessibilityState={{ selected: active }}
            >
              <Text style={[styles.quickChipText, active && styles.quickChipTextActive]}>
                {t(p.label)}
              </Text>
            </Pressable>
          );
        })}
      </View>

      <ScrollView
        ref={dayScrollRef}
        horizontal
        showsHorizontalScrollIndicator={false}
        showsVerticalScrollIndicator={false}
        style={styles.daysScroll}
        contentContainerStyle={styles.daysRow}
      >
        {days.map((d) => {
          const active = d.key === selectedDayKey;
          return (
            <Pressable
              key={d.key}
              onPress={() => pickDay(d.day)}
              style={[styles.dayBtn, active && styles.dayBtnActive]}
            >
              <Text style={[styles.dayWd, active && styles.dayTextActive]} numberOfLines={1}>
                {d.label}
              </Text>
              <Text style={[styles.dayNr, active && styles.dayTextActive]}>{d.day.getDate()}</Text>
              <Text style={[styles.dayMonth, active && styles.dayTextActive]}>{d.month}</Text>
            </Pressable>
          );
        })}
      </ScrollView>

      <View style={styles.timeRow}>
        <ScrollView
          ref={hourScrollRef}
          style={styles.timeCol}
          contentContainerStyle={styles.timeColContent}
          showsVerticalScrollIndicator={false}
          snapToInterval={TIME_ITEM_H}
          decelerationRate="fast"
          nestedScrollEnabled
          overScrollMode="never"
        >
          {hours.map((h) => {
            const active = draft.getHours() === h;
            return (
              <Pressable
                key={`h-${h}`}
                onPress={() => {
                  const next = clampToFuture(
                    new Date(
                      draft.getFullYear(),
                      draft.getMonth(),
                      draft.getDate(),
                      h,
                      draft.getMinutes(),
                      0,
                      0
                    )
                  );
                  setDraft(next);
                  scrollToDraft(next, true);
                }}
                style={[styles.timeItem, active && styles.timeItemActive]}
              >
                <Text style={[styles.timeText, active && styles.timeTextActive]}>
                  {String(h).padStart(2, '0')}
                </Text>
              </Pressable>
            );
          })}
        </ScrollView>
        <Text style={styles.timeSep}>:</Text>
        <ScrollView
          ref={minuteScrollRef}
          style={styles.timeCol}
          contentContainerStyle={styles.timeColContent}
          showsVerticalScrollIndicator={false}
          snapToInterval={TIME_ITEM_H}
          decelerationRate="fast"
          nestedScrollEnabled
          overScrollMode="never"
        >
          {minutes.map((m) => {
            const active = snapMinutes(draft.getMinutes()) === m;
            return (
              <Pressable
                key={`m-${m}`}
                onPress={() => {
                  const next = clampToFuture(
                    new Date(
                      draft.getFullYear(),
                      draft.getMonth(),
                      draft.getDate(),
                      draft.getHours(),
                      m,
                      0,
                      0
                    )
                  );
                  setDraft(next);
                  scrollToDraft(next, true);
                }}
                style={[styles.timeItem, active && styles.timeItemActive]}
              >
                <Text style={[styles.timeText, active && styles.timeTextActive]}>
                  {String(m).padStart(2, '0')}
                </Text>
              </Pressable>
            );
          })}
        </ScrollView>
      </View>

      <Text style={styles.preview}>{pickupTriggerLabel(draft, nowTick)}</Text>
      <Pressable onPress={confirm} style={styles.confirmBtn}>
        <Text style={styles.confirmText}>{t("Bevestigen")}</Text>
      </Pressable>
    </>
  );

  if (variant === 'nexa') {
    return (
      <>
        <NexaGlowCard contentStyle={{ padding: 14 }}>
          <View style={nexaPick.header}>
            <Ionicons name="calendar" size={20} color={nexaTheme.color.orangeHot} />
            <Text style={[nexaPick.headerTitle, { color: nexaSurfaceText(light) }]}>
              {t('Ophaaltijd')}
            </Text>
          </View>
          <View style={nexaPick.segRow}>
            <Pressable
              onPress={() => {
                setNexaMode('now');
                onTimingChange?.('now');
                onChange(defaultPickupDate(10));
              }}
              style={[nexaPick.seg, isNowMode && nexaPick.segActiveWrap]}
              accessibilityRole="button"
              accessibilityState={{ selected: isNowMode }}
            >
              {isNowMode ? (
                <LinearGradient
                  colors={['#3BA0FF', nexaTheme.color.blueBright, '#055FBF']}
                  start={{ x: 0, y: 0 }}
                  end={{ x: 1, y: 1 }}
                  style={nexaPick.segGrad}
                >
                  <Ionicons name="flash" size={16} color="#fff" />
                  <Text style={nexaPick.segTextOn}>{t('Nu')}</Text>
                </LinearGradient>
              ) : (
                <View style={[nexaPick.segIdle, light && nexaPick.segIdleLight]}>
                  <Ionicons
                    name="flash-outline"
                    size={16}
                    color={nexaSurfaceMuted(light)}
                  />
                  <Text style={[nexaPick.segTextOff, { color: nexaSurfaceMuted(light) }]}>
                    {t('Nu')}
                  </Text>
                </View>
              )}
            </Pressable>
            <Pressable
              onPress={() => {
                setNexaMode('later');
                onTimingChange?.('later');
                setOpen(true);
              }}
              style={[nexaPick.seg, !isNowMode && nexaPick.segActiveWrap]}
              accessibilityRole="button"
              accessibilityState={{ selected: !isNowMode }}
            >
              {!isNowMode ? (
                <LinearGradient
                  colors={['#3BA0FF', nexaTheme.color.blueBright, '#055FBF']}
                  start={{ x: 0, y: 0 }}
                  end={{ x: 1, y: 1 }}
                  style={nexaPick.segGrad}
                >
                  <Ionicons name="calendar" size={16} color="#fff" />
                  <Text style={nexaPick.segTextOn}>{t('Later')}</Text>
                </LinearGradient>
              ) : (
                <View style={[nexaPick.segIdle, light && nexaPick.segIdleLight]}>
                  <Ionicons
                    name="calendar-outline"
                    size={16}
                    color={nexaSurfaceMuted(light)}
                  />
                  <Text style={[nexaPick.segTextOff, { color: nexaSurfaceMuted(light) }]}>
                    {t('Later')}
                  </Text>
                </View>
              )}
            </Pressable>
          </View>
          {!isNowMode ? (
            <Pressable onPress={() => setOpen(true)} style={nexaPick.whenRow}>
              <Text style={[nexaPick.whenText, { color: nexaSurfaceText(light) }]}>
                {pickupTriggerLabel(value, nowTick)}
              </Text>
              <Ionicons name="chevron-forward" size={16} color={nexaSurfaceMuted(light)} />
            </Pressable>
          ) : null}
          {error ? <Text style={styles.fieldError}>{error}</Text> : null}
        </NexaGlowCard>

        {embedded ? (
          open ? <View style={styles.embeddedSheet}>{sheet}</View> : null
        ) : (
          <AppModal visible={open} onRequestClose={() => setOpen(false)} panelStyle={styles.sheet}>
            {sheet}
          </AppModal>
        )}
      </>
    );
  }

  return (
    <>
      <Text style={styles.fieldLabel}>{t("Ophalen")}</Text>
      <Pressable
        onPress={() => setOpen(true)}
        style={[styles.trigger, error ? styles.triggerError : null]}
        accessibilityRole="button"
        accessibilityLabel={t("Kies ophaaldatum en -tijd")}
      >
        <Text style={styles.triggerText}>{pickupTriggerLabel(value, nowTick)}</Text>
        <Text style={styles.chevron}>▼</Text>
      </Pressable>
      {error ? <Text style={styles.fieldError}>{error}</Text> : null}

      {embedded ? (
        open ? <View style={styles.embeddedSheet}>{sheet}</View> : null
      ) : (
        <AppModal visible={open} onRequestClose={() => setOpen(false)} panelStyle={styles.sheet}>
          {sheet}
        </AppModal>
      )}
    </>
  );
}

const nexaPick = StyleSheet.create({
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    marginBottom: 12,
  },
  headerTitle: {
    fontSize: 15,
    fontWeight: '800',
  },
  segRow: {
    flexDirection: 'row',
    gap: 10,
  },
  seg: {
    flex: 1,
    borderRadius: 14,
    overflow: 'hidden',
    minHeight: 48,
  },
  segActiveWrap: {
    shadowColor: '#087DFF',
    shadowOpacity: 0.45,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 0 },
    elevation: 4,
  },
  segGrad: {
    flex: 1,
    minHeight: 48,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingHorizontal: 12,
  },
  segIdle: {
    flex: 1,
    minHeight: 48,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    borderRadius: 14,
    borderWidth: 1.5,
    borderColor: 'rgba(110,190,255,0.35)',
    backgroundColor: 'rgba(16,37,66,0.55)',
    paddingHorizontal: 12,
  },
  segIdleLight: {
    backgroundColor: 'rgba(255,255,255,0.75)',
    borderColor: 'rgba(8,125,255,0.28)',
  },
  segTextOn: {
    color: '#fff',
    fontSize: 15,
    fontWeight: '800',
  },
  segTextOff: {
    fontSize: 15,
    fontWeight: '700',
  },
  whenRow: {
    marginTop: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  whenText: {
    flex: 1,
    fontSize: 14,
    fontWeight: '700',
  },
});

function makeStyles(colors: ColorPalette) {
  return StyleSheet.create({
    embeddedSheet: {
      marginTop: 12,
      paddingTop: 12,
      borderTopWidth: StyleSheet.hairlineWidth,
      borderTopColor: colors.border,
    },
    fieldLabel: {
      color: colors.muted,
      fontSize: 12,
      fontWeight: '700',
      textTransform: 'uppercase',
      letterSpacing: 0.4,
      marginBottom: 8,
    },
    trigger: {
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-between',
      borderWidth: 1,
      borderColor: colors.border,
      backgroundColor: colors.inputBg,
      borderRadius: 14,
      paddingHorizontal: 16,
      paddingVertical: 16,
      minHeight: 56,
    },
    triggerError: {
      borderColor: colors.danger,
    },
    triggerText: {
      color: colors.text,
      fontSize: 17,
      fontWeight: '700',
      flex: 1,
      paddingRight: 8,
    },
    chevron: {
      color: colors.muted,
      fontSize: 14,
    },
    fieldError: {
      color: colors.danger,
      fontSize: 13,
      fontWeight: '600',
      marginTop: 8,
    },
    sheet: {
      maxHeight: '78%',
      paddingHorizontal: 16,
      paddingTop: 16,
      paddingBottom: 16,
    },
    sheetTitle: {
      color: colors.text,
      fontSize: 18,
      fontWeight: '700',
      marginBottom: 12,
    },
    quickRow: {
      flexDirection: 'row',
      flexWrap: 'nowrap',
      alignItems: 'stretch',
      gap: 6,
      marginBottom: 12,
    },
    quickChip: {
      flex: 1,
      borderRadius: 999,
      borderWidth: 1,
      borderColor: colors.border,
      backgroundColor: colors.inputBg,
      paddingVertical: 10,
      paddingHorizontal: 6,
      alignItems: 'center',
      justifyContent: 'center',
    },
    quickChipActive: {
      backgroundColor: colors.primary,
      borderColor: colors.primary,
    },
    quickChipText: {
      color: colors.text,
      fontSize: 11,
      fontWeight: '700',
      textAlign: 'center',
    },
    quickChipTextActive: {
      color: '#FFFFFF',
    },
    daysScroll: {
      marginBottom: 0,
      flexGrow: 0,
    },
    daysRow: {
      gap: 8,
      paddingBottom: 0,
      paddingRight: 4,
    },
    dayBtn: {
      minWidth: 76,
      borderRadius: 12,
      borderWidth: 1,
      borderColor: colors.border,
      paddingVertical: 10,
      paddingHorizontal: 12,
      alignItems: 'center',
      backgroundColor: colors.inputBg,
    },
    dayBtnActive: {
      backgroundColor: colors.primary,
      borderColor: colors.primary,
    },
    dayWd: {
      color: colors.muted,
      fontSize: 11,
      fontWeight: '600',
      marginBottom: 2,
    },
    dayNr: {
      color: colors.text,
      fontSize: 16,
      fontWeight: '700',
    },
    dayMonth: {
      color: colors.muted,
      fontSize: 11,
      fontWeight: '600',
      marginTop: 2,
      textTransform: 'lowercase',
    },
    dayTextActive: {
      color: '#FFFFFF',
    },
    timeRow: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 8,
      height: TIME_VIEWPORT_H,
      marginTop: 20,
      marginBottom: 12,
    },
    timeCol: {
      flex: 1,
      height: TIME_VIEWPORT_H,
      borderWidth: 1,
      borderColor: colors.border,
      borderRadius: 12,
      backgroundColor: colors.inputBg,
      overflow: 'hidden',
    },
    timeColContent: {
      paddingVertical: TIME_PAD,
    },
    timeSep: {
      color: colors.text,
      fontSize: 22,
      fontWeight: '700',
    },
    timeItem: {
      height: TIME_ITEM_H,
      alignItems: 'center',
      justifyContent: 'center',
    },
    timeItemActive: {
      backgroundColor: colors.primary + '33',
    },
    timeText: {
      color: colors.muted,
      fontSize: 20,
      fontWeight: '600',
    },
    timeTextActive: {
      color: colors.primary,
      fontWeight: '800',
    },
    preview: {
      color: colors.text,
      fontSize: 15,
      fontWeight: '700',
      textAlign: 'center',
      marginBottom: 10,
    },
    confirmBtn: {
      backgroundColor: colors.primary,
      borderRadius: 14,
      paddingVertical: 14,
      alignItems: 'center',
    },
    confirmText: {
      color: '#FFFFFF',
      fontSize: 16,
      fontWeight: '700',
    },
  });
}
