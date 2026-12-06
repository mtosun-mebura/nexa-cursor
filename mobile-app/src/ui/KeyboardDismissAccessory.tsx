import React, { useEffect, useRef, useState } from 'react';
import {
  Dimensions,
  InputAccessoryView,
  Keyboard,
  Platform,
  Pressable,
  StyleSheet,
  Text,
  TextInputProps,
  View,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { t } from '../i18n';
import { useThemeColors } from '../theme/ThemeContext';

/** Alleen nog voor speciale cases (bijv. voertuigformulier met eigen nativeIDs). */
export const NEXA_KEYBOARD_DISMISS_ACCESSORY_ID = 'nexa-keyboard-dismiss';

export function isKeyboardWithoutReturnKey(
  keyboardType?: string | null,
): boolean {
  return (
    keyboardType === 'number-pad' ||
    keyboardType === 'phone-pad' ||
    keyboardType === 'decimal-pad'
  );
}

/**
 * iOS cijferpads hebben geen return-toets → native toolbar met "Klaar".
 * Normale toetsenborden: niets (blauwe vink / return volstaat).
 * Nooit een lege inputAccessoryViewID zetten — dat blokkeert de native Done-balk.
 */
export function numberPadDismissProps(
  keyboardType?: string | null,
): Pick<TextInputProps, 'inputAccessoryViewButtonLabel' | 'returnKeyType'> {
  if (Platform.OS !== 'ios' || !isKeyboardWithoutReturnKey(keyboardType)) {
    return {};
  }
  return {
    inputAccessoryViewButtonLabel: t('Klaar'),
    returnKeyType: 'done',
  };
}

/**
 * iOS: InputAccessoryView alleen als `nativeIDs` gezet zijn (zeldzaam).
 * Android: balk boven het toetsenbord (geen Done op cijferpads).
 */
export function KeyboardDismissAccessory({
  nativeIDs = [],
  androidBar = true,
}: {
  nativeIDs?: readonly string[];
  androidBar?: boolean;
}) {
  const colors = useThemeColors();
  const keyboardTopRef = useRef<number | null>(null);
  const [androidBottom, setAndroidBottom] = useState<number | null>(null);
  const [iosReady, setIosReady] = useState(Platform.OS !== 'ios');

  useEffect(() => {
    setIosReady(true);
  }, []);

  useEffect(() => {
    if (Platform.OS === 'ios' || !androidBar) return;

    const sync = () => {
      const top = keyboardTopRef.current;
      if (top == null) {
        setAndroidBottom(null);
        return;
      }
      const windowHeight = Dimensions.get('window').height;
      setAndroidBottom(Math.max(0, Math.round(windowHeight - top)));
    };

    const show = Keyboard.addListener('keyboardDidShow', (event) => {
      keyboardTopRef.current = event.endCoordinates.screenY;
      sync();
    });
    const hide = Keyboard.addListener('keyboardDidHide', () => {
      keyboardTopRef.current = null;
      setAndroidBottom(null);
    });
    const dimensions = Dimensions.addEventListener('change', sync);

    return () => {
      show.remove();
      hide.remove();
      dimensions.remove();
    };
  }, [androidBar]);

  const renderBar = () => (
    <View style={[styles.bar, { backgroundColor: colors.card, borderTopColor: colors.border }]}>
      <Pressable
        onPress={() => Keyboard.dismiss()}
        accessibilityRole="button"
        accessibilityLabel={t('Toetsenbord verbergen')}
        hitSlop={8}
        style={styles.button}
      >
        <Text style={[styles.doneLabel, { color: colors.primary }]}>{t('Klaar')}</Text>
        <Ionicons name="chevron-down" size={20} color={colors.primary} />
      </Pressable>
    </View>
  );

  if (Platform.OS === 'ios') {
    if (!iosReady || nativeIDs.length === 0) return null;
    return (
      <>
        {nativeIDs.map((nativeID) => (
          <InputAccessoryView
            key={nativeID}
            nativeID={nativeID}
            backgroundColor={colors.card}
            style={styles.accessory}
          >
            {renderBar()}
          </InputAccessoryView>
        ))}
      </>
    );
  }

  if (!androidBar || androidBottom == null) return null;

  return (
    <View pointerEvents="box-none" style={[styles.androidWrap, { bottom: androidBottom }]}>
      {renderBar()}
    </View>
  );
}

const styles = StyleSheet.create({
  accessory: {
    height: 44,
  },
  bar: {
    height: 44,
    width: '100%',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'flex-end',
    paddingRight: 6,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  button: {
    height: 44,
    paddingHorizontal: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 4,
  },
  doneLabel: {
    fontSize: 16,
    fontWeight: '700',
  },
  androidWrap: {
    position: 'absolute',
    left: 0,
    right: 0,
    zIndex: 30,
    elevation: 24,
  },
});
