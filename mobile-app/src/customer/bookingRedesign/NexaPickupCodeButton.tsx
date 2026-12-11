import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import React from 'react';
import { Pressable, StyleSheet, Text } from 'react-native';
import { t } from '../../i18n';
import { useTheme } from '../../theme/ThemeContext';

/** Knop “Ophaalcode bekijken” — CURSOR_OPHAALCODE_BUTTON.md */
export function NexaPickupCodeButton({
  onPress,
  compact = false,
}: {
  onPress: () => void;
  /** Gevulde oranje knop, gecentreerd, voor de ingeklapte ritkaart. */
  compact?: boolean;
}) {
  const { colorScheme } = useTheme();
  const light = colorScheme === 'light';
  const label = (
    <>
      <Ionicons
        name="shield-checkmark"
        size={compact ? 18 : 22}
        color={compact ? '#FFFFFF' : light ? '#C2410C' : '#F7A028'}
      />
      <Text
        style={[
          styles.label,
          compact ? styles.labelCompact : light ? styles.labelLight : styles.labelDark,
        ]}
      >
        {t('Ophaalcode bekijken')}
      </Text>
    </>
  );

  if (compact) {
    return (
      <Pressable
        onPress={onPress}
        style={({ pressed }) => [styles.compactWrap, pressed && styles.pressed]}
        accessibilityRole="button"
        accessibilityLabel={t('Ophaalcode bekijken')}
      >
        <LinearGradient
          colors={['#FFB133', '#FF7A00']}
          start={{ x: 0, y: 0 }}
          end={{ x: 1, y: 1 }}
          style={styles.compactFill}
        >
          {label}
        </LinearGradient>
      </Pressable>
    );
  }

  return (
    <Pressable
      onPress={onPress}
      style={({ pressed }) => [
        styles.btn,
        light ? styles.btnLight : styles.btnDark,
        pressed && styles.pressed,
      ]}
      accessibilityRole="button"
      accessibilityLabel={t('Ophaalcode bekijken')}
    >
      {label}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  btn: {
    minHeight: 52,
    height: 52,
    borderRadius: 16,
    borderWidth: 2,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 10,
    paddingHorizontal: 16,
  },
  btnDark: {
    backgroundColor: '#152A48',
    borderColor: '#DA8B2C',
  },
  btnLight: {
    backgroundColor: '#FFF8EE',
    borderColor: '#E9B66C',
  },
  pressed: {
    opacity: 0.88,
  },
  label: {
    fontSize: 16,
    fontWeight: '800',
  },
  labelDark: {
    color: '#FFFFFF',
  },
  labelLight: {
    color: '#0A1A34',
  },
  labelCompact: {
    color: '#FFFFFF',
    fontSize: 16,
  },
  compactWrap: {
    alignSelf: 'stretch',
    marginTop: 12,
    borderRadius: 16,
    overflow: 'hidden',
  },
  compactFill: {
    minHeight: 48,
    paddingHorizontal: 22,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
});
