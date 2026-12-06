import { t } from '../i18n';
import React, { useMemo, useState } from 'react';
import {
  ActivityIndicator,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
  ViewStyle,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { ColorPalette } from '../config';
import { useThemeColors } from '../theme/ThemeContext';
import { useOptionalDriverAccent } from '../theme/driverAccent';
import { compactInputProps } from './androidText';
import { numberPadDismissProps } from './KeyboardDismissAccessory';

export function Screen({
  children,
  style,
}: {
  children: React.ReactNode;
  style?: ViewStyle | ViewStyle[] | false | null;
}) {
  const colors = useThemeColors();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  return <View style={[styles.screen, style]}>{children}</View>;
}

export function Title({ children }: { children: React.ReactNode }) {
  const colors = useThemeColors();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  return <Text style={styles.title}>{children}</Text>;
}

export function Subtitle({ children }: { children: React.ReactNode }) {
  const colors = useThemeColors();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  return <Text style={styles.subtitle}>{children}</Text>;
}

export function Card({ children }: { children: React.ReactNode }) {
  const colors = useThemeColors();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  // Neutrale rand — themakleur alleen op rittenkaarten en tabknoppen, niet op profiel/kaarten.
  return <View style={styles.card}>{children}</View>;
}

export function Field({
  label,
  value,
  onChangeText,
  secureTextEntry,
  keyboardType,
  autoCapitalize,
  placeholder,
  autoComplete,
  textContentType,
  multiline,
  rightAccessory,
  confirmed,
  inputRef,
  returnKeyType,
  onSubmitEditing,
  onClear,
  clearAccessibilityLabel,
  error,
  inputAccessoryViewID,
  headingIcon,
  inputFontSize,
}: {
  label: string;
  value: string;
  onChangeText: (v: string) => void;
  secureTextEntry?: boolean;
  keyboardType?: 'default' | 'email-address' | 'number-pad' | 'phone-pad' | 'url';
  autoCapitalize?: 'none' | 'sentences' | 'words' | 'characters';
  placeholder?: string;
  autoComplete?: 'off' | 'email' | 'password' | 'username' | 'tel' | 'name';
  textContentType?:
    | 'none'
    | 'emailAddress'
    | 'password'
    | 'username'
    | 'telephoneNumber'
    | 'name'
    | 'oneTimeCode';
  multiline?: boolean;
  rightAccessory?: React.ReactNode;
  confirmed?: boolean;
  inputRef?: React.RefObject<TextInput | null>;
  returnKeyType?: 'done' | 'next' | 'search' | 'go';
  onSubmitEditing?: () => void;
  /** Wis-kruisje rechts in het veld (zichtbaar bij niet-lege waarde). */
  onClear?: () => void;
  clearAccessibilityLabel?: string;
  error?: string | null;
  /** iOS: alleen zetten als je een eigen InputAccessoryView koppelt. */
  inputAccessoryViewID?: string;
  /** Oranje icoon vóór het label, als sectiekop. */
  headingIcon?: React.ComponentProps<typeof Ionicons>['name'];
  inputFontSize?: number;
}) {
  const colors = useThemeColors();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  const [passwordVisible, setPasswordVisible] = useState(false);
  const padDismiss = numberPadDismissProps(keyboardType);

  const showError = !!error;
  const showPasswordToggle = !!secureTextEntry;
  const accessory = rightAccessory
    ? rightAccessory
    : showPasswordToggle ? (
        <Pressable
          onPress={() => setPasswordVisible((v) => !v)}
          hitSlop={8}
          style={styles.passwordToggle}
          accessibilityRole="button"
          accessibilityLabel={passwordVisible ? t("Wachtwoord verbergen") : t("Wachtwoord tonen")}
        >
          <Ionicons
            name={passwordVisible ? 'eye-off-outline' : 'eye-outline'}
            size={22}
            color={colors.muted}
          />
        </Pressable>
      ) : null;

  // `textContentType="none"` blocks the iOS keyboard; never pass it through.
  const resolvedTextContentType =
    textContentType === 'none'
      ? undefined
      : textContentType
        || (secureTextEntry
          ? 'password'
          : keyboardType === 'email-address'
            ? 'emailAddress'
            : keyboardType === 'phone-pad'
              ? 'telephoneNumber'
              : undefined);

  const inputProps = {
    ref: inputRef,
    value,
    onChangeText,
    editable: true as const,
    showSoftInputOnFocus: true as const,
    secureTextEntry: !!secureTextEntry && !passwordVisible,
    keyboardType,
    autoCapitalize,
    placeholder,
    placeholderTextColor: colors.muted,
    autoCorrect: false as const,
    spellCheck: false as const,
    autoComplete: secureTextEntry
      ? ('password' as const)
      : keyboardType === 'email-address'
        ? ('email' as const)
        : autoComplete,
    textContentType: resolvedTextContentType,
    blurOnSubmit: !multiline,
    returnKeyType: padDismiss.returnKeyType ?? returnKeyType,
    onSubmitEditing,
    multiline,
    textAlignVertical: (multiline ? 'top' : 'center') as 'top' | 'center',
    ...(padDismiss.inputAccessoryViewButtonLabel
      ? { inputAccessoryViewButtonLabel: padDismiss.inputAccessoryViewButtonLabel }
      : {}),
    ...(inputAccessoryViewID ? { inputAccessoryViewID } : {}),
  };

  const showClear = !!onClear && value.trim().length > 0;
  const useWrap = !!accessory || (!!confirmed && !showError) || !!onClear;

  return (
    <View style={styles.field}>
      {label ? (
        headingIcon ? (
          <View style={styles.labelRow}>
            <Ionicons name={headingIcon} size={20} color="#FF8A00" />
            <Text style={styles.labelHeading}>{label}</Text>
          </View>
        ) : (
          <Text style={styles.label}>{label}</Text>
        )
      ) : null}
      {useWrap ? (
        <View
          collapsable={false}
          style={[
            styles.inputWrap,
            confirmed && !showError && styles.inputWrapConfirmed,
            showError && styles.inputWrapError,
          ]}
        >
          <TextInput
            {...inputProps}
            {...compactInputProps}
            style={[
              styles.input,
              styles.inputInWrap,
              multiline && styles.inputMultiline,
              inputFontSize ? { fontSize: inputFontSize } : null,
              (!!accessory || showClear) && styles.inputWithAccessory,
            ]}
          />
          {confirmed && !showError ? (
            <Text style={styles.checkMark} pointerEvents="none">
              ✓
            </Text>
          ) : null}
          {showClear ? (
            <Pressable
              onPress={onClear}
              hitSlop={8}
              style={styles.clearBtn}
              accessibilityRole="button"
              accessibilityLabel={clearAccessibilityLabel || `${label} wissen`}
            >
              <Ionicons name="close-circle" size={20} color={colors.muted} />
            </Pressable>
          ) : null}
          {accessory ? (
            <View style={styles.accessory} pointerEvents="box-none">
              {accessory}
            </View>
          ) : null}
        </View>
      ) : (
        <TextInput
          {...inputProps}
          {...compactInputProps}
          style={[
            styles.input,
            multiline && styles.inputMultiline,
            inputFontSize ? { fontSize: inputFontSize } : null,
            showError && styles.inputError,
          ]}
        />
      )}
      {showError ? <Text style={styles.fieldError}>{error}</Text> : null}
    </View>
  );
}

export function PrimaryButton({
  title,
  onPress,
  loading,
  disabled,
}: {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
}) {
  const colors = useThemeColors();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || loading}
      style={({ pressed }) => [
        styles.primaryBtn,
        (disabled || loading) && styles.btnDisabled,
        pressed && !disabled && !loading && styles.primaryPressed,
      ]}
    >
      {loading ? (
        <ActivityIndicator color="#fff" />
      ) : (
        <Text style={styles.primaryBtnText}>{title}</Text>
      )}
    </Pressable>
  );
}

export function GhostButton({
  title,
  onPress,
  danger,
}: {
  title: string;
  onPress: () => void;
  danger?: boolean;
}) {
  const colors = useThemeColors();
  const accent = useOptionalDriverAccent();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  return (
    <Pressable
      onPress={onPress}
      style={[styles.ghostBtn, accent && { borderColor: accent.border }, danger && styles.dangerBtn]}
    >
      <Text style={[styles.ghostBtnText, danger && styles.dangerBtnText]}>{title}</Text>
    </Pressable>
  );
}

export function ErrorText({ children }: { children?: string | null }) {
  const colors = useThemeColors();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  if (!children) return null;
  return <Text style={styles.error}>{children}</Text>;
}

export function SuccessText({ children }: { children?: string | null }) {
  const colors = useThemeColors();
  const styles = useMemo(() => makeStyles(colors), [colors]);
  if (!children) return null;
  return <Text style={styles.success}>{children}</Text>;
}

function makeStyles(colors: ColorPalette) {
  return StyleSheet.create({
    screen: {
      flex: 1,
      minHeight: 0,
      backgroundColor: colors.bg,
      paddingHorizontal: 12,
      paddingTop: 24,
      paddingBottom: 28,
    },
    title: {
      color: colors.text,
      fontSize: 28,
      fontWeight: '700',
      marginBottom: 8,
    },
    subtitle: {
      color: colors.muted,
      fontSize: 15,
      lineHeight: 22,
      marginBottom: 22,
    },
    card: {
      backgroundColor: colors.card,
      borderColor: colors.border,
      borderWidth: 1,
      borderRadius: 18,
      padding: 16,
      marginBottom: 12,
    },
    field: { marginBottom: 14 },
    label: {
      color: colors.muted,
      fontSize: 12,
      fontWeight: '700',
      marginBottom: 6,
      textTransform: 'uppercase',
      letterSpacing: 0.4,
    },
    labelRow: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 8,
      marginBottom: 8,
    },
    labelHeading: {
      color: colors.text,
      fontSize: 15,
      fontWeight: '800',
    },
    input: {
      borderWidth: 1,
      borderColor: colors.border,
      borderRadius: 12,
      paddingHorizontal: 14,
      paddingVertical: 12,
      color: colors.text,
      fontSize: 16,
      backgroundColor: colors.inputBg,
    },
    inputError: {
      borderColor: colors.danger,
    },
    inputWrap: {
      flexDirection: 'row',
      alignItems: 'center',
      borderWidth: 1,
      borderColor: colors.border,
      borderRadius: 12,
      backgroundColor: colors.inputBg,
      paddingRight: 6,
    },
    inputWrapConfirmed: {
      borderColor: colors.border,
    },
    inputWrapError: {
      borderColor: colors.danger,
    },
    fieldError: {
      color: colors.danger,
      fontSize: 13,
      marginTop: 6,
      marginBottom: 0,
    },
    inputInWrap: {
      flex: 1,
      minWidth: 0,
      minHeight: 48,
      borderWidth: 0,
      backgroundColor: 'transparent',
      marginBottom: 0,
    },
    inputWithAccessory: {
      paddingRight: 4,
    },
    accessory: {
      marginLeft: 2,
    },
    clearBtn: {
      width: 32,
      height: 36,
      alignItems: 'center',
      justifyContent: 'center',
      marginLeft: 2,
    },
    passwordToggle: {
      paddingHorizontal: 8,
      paddingVertical: 8,
      justifyContent: 'center',
      alignItems: 'center',
    },
    checkMark: {
      color: colors.success,
      fontSize: 18,
      fontWeight: '700',
      paddingHorizontal: 6,
    },
    inputMultiline: {
      minHeight: 88,
    },
    primaryBtn: {
      backgroundColor: colors.primary,
      borderRadius: 14,
      paddingVertical: 14,
      alignItems: 'center',
      justifyContent: 'center',
      marginTop: 8,
      width: '100%',
    },
    primaryPressed: { backgroundColor: colors.primaryPressed },
    primaryBtnText: { color: '#fff', fontSize: 16, fontWeight: '700' },
    btnDisabled: { opacity: 0.55 },
    ghostBtn: {
      borderRadius: 14,
      paddingVertical: 14,
      alignItems: 'center',
      justifyContent: 'center',
      marginTop: 8,
      width: '100%',
      borderWidth: 1,
      borderColor: colors.border,
    },
    ghostBtnText: { color: colors.muted, fontSize: 15, fontWeight: '600' },
    dangerBtn: {
      backgroundColor: 'transparent',
      borderColor: colors.danger,
    },
    dangerBtnText: {
      color: colors.danger,
      fontWeight: '700',
    },
    error: {
      color: colors.danger,
      marginTop: 8,
      marginBottom: 4,
      fontSize: 14,
      fontWeight: '600',
      lineHeight: 20,
    },
    success: {
      color: colors.success,
      fontSize: 15,
      lineHeight: 22,
      fontWeight: '700',
      marginTop: 4,
      marginBottom: 12,
    },
  });
}
