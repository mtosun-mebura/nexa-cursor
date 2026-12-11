import React, { useMemo, useState } from 'react';
import {
  Image,
  Linking,
  Pressable,
  ScrollView,
  StatusBar,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { Ionicons, MaterialCommunityIcons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { AppModal } from '../ui/AppModal';
import { GhostButton } from '../ui/components';
import { useI18n, t } from '../i18n';
import { NexaGlowCard } from '../customer/bookingRedesign/NexaGlowCard';
import { NexaScreenBackdrop } from '../customer/bookingRedesign/NexaScreenBackdrop';
import { nexaBookingTheme as theme } from '../customer/bookingRedesign/theme';
import { useTheme, useThemeColors } from '../theme/ThemeContext';
import { AppearanceControls } from '../ui/AppearanceControls';
import { APP_CHROME_HEIGHT } from '../ui/appChrome';
import { AppPageHeader } from '../ui/AppPageHeader';
import { fitLineFontProps } from '../ui/androidText';

const HELP_EMAIL = 'info@nexasuite.nl';
const HELP_SUBJECT = 'Help bij de NEXA Taxi app';
const HELP_URL = `mailto:${HELP_EMAIL}?subject=${encodeURIComponent(HELP_SUBJECT)}`;

const bookingArt = require('../../assets/taxi-booking-background.png');

export function WelcomeScreen({
  onLogin,
  onCustomer,
  onMarketplaceRegister,
}: {
  onLogin: () => void;
  onCustomer: () => void;
  onMarketplaceRegister: () => void;
}) {
  const colors = useThemeColors();
  const { colorScheme } = useTheme();
  const light = colorScheme === 'light';
  useI18n();
  const insets = useSafeAreaInsets();
  const styles = useMemo(() => makeStyles(light), [light]);
  const { width: windowWidth } = useWindowDimensions();
  const heroWidth = Math.min(windowWidth, 640);
  // Route-streep eindigt op ~37% (licht) / ~40% (donker) van de map. Titel eronder.
  const mapAspect = light ? 1024 / 768 : 1536 / 1024;
  const routeBottom = (windowWidth / mapAspect) * (light ? 0.37 : 0.41);
  const titleTop = Math.max(20, routeBottom - insets.top - APP_CHROME_HEIGHT + 18);
  const accent = light ? '#1D4ED8' : '#8eb6ff';
  const [helpOpen, setHelpOpen] = useState(false);

  async function openHelp() {
    try {
      await Linking.openURL(HELP_URL);
    } catch {
      setHelpOpen(true);
    }
  }

  return (
    <View style={[styles.screen, { backgroundColor: light ? '#FFFFFF' : theme.color.navy900 }]}>
      <NexaScreenBackdrop />
      <View style={styles.foreground}>
      <StatusBar barStyle={light ? 'dark-content' : 'light-content'} />
      <AppPageHeader
        chrome={light ? 'theme' : 'onDark'}
        right={<AppearanceControls tone={light ? 'theme' : 'onDark'} />}
      />
      <ScrollView
        style={styles.scroll}
        contentContainerStyle={styles.content}
        showsVerticalScrollIndicator={false}
      >
        <View style={[styles.hero, { width: heroWidth }]}>
          <View style={[styles.heroCopy, { paddingTop: titleTop }]}>
            <Text
              style={styles.title}
              accessibilityRole="header"
              numberOfLines={1}
              adjustsFontSizeToFit
              {...fitLineFontProps}
              minimumFontScale={0.7}
            >
              {t('Welkom bij NEXA Taxi')}
            </Text>
            <Text style={styles.lead}>{t('Maak hieronder je keuze:')}</Text>
          </View>
        </View>
        <View style={styles.column}>
          <View style={styles.booking}>
            <Image
              source={bookingArt}
              style={styles.bookingArt}
              resizeMode="cover"
              accessible={false}
            />
            <LinearGradient
              colors={[
                'rgba(0,40,115,0.96)',
                'rgba(0,42,115,0.82)',
                'rgba(0,42,115,0.08)',
              ]}
              locations={[0, 0.46, 0.78]}
              start={{ x: 0, y: 0.5 }}
              end={{ x: 1, y: 0.5 }}
              style={StyleSheet.absoluteFill}
              pointerEvents="none"
            />
            <View style={styles.bookingCopy}>
              <MaterialCommunityIcons name="taxi" size={40} color="#ffffff" />
              <Text style={styles.bookingTitle}>{t('Taxi boeken')}</Text>
              <Text
                style={styles.bookingBody}
                numberOfLines={1}
                adjustsFontSizeToFit
                {...fitLineFontProps}
                minimumFontScale={0.75}
              >
                {t('Plan je rit en volg je taxi live.')}
              </Text>
              <Pressable
                onPress={onCustomer}
                accessibilityRole="button"
                accessibilityLabel={t('Taxi boeken')}
                style={({ pressed }) => [styles.bookAction, pressed && styles.pressed]}
              >
                <Text style={styles.bookActionText}>{t('Taxi boeken')}</Text>
                <Ionicons name="chevron-forward" size={22} color="#071323" />
              </Pressable>
            </View>
          </View>

          <NexaGlowCard style={styles.rowCard}>
            <Pressable
              onPress={onLogin}
              accessibilityRole="button"
              accessibilityLabel={t('Inloggen')}
              style={({ pressed }) => [styles.row, pressed && styles.pressed]}
            >
              <View style={styles.tile}>
                <MaterialCommunityIcons name="steering" size={40} color={accent} />
              </View>
              <View style={styles.rowCopy}>
                <Text style={styles.rowTitle}>{t('Inloggen')}</Text>
                <Text style={styles.rowBody}>
                  {t('Voor chauffeurs en zakelijke gebruikers.')}
                </Text>
              </View>
              <Ionicons name="chevron-forward" size={22} color={accent} />
            </Pressable>
          </NexaGlowCard>

          <NexaGlowCard style={styles.rowCard}>
            <Pressable
              onPress={onMarketplaceRegister}
              accessibilityRole="button"
              accessibilityLabel={t('Taxibedrijf registreren')}
              style={({ pressed }) => [styles.row, pressed && styles.pressed]}
            >
              <View style={styles.tile}>
                <MaterialCommunityIcons name="office-building" size={40} color={accent} />
              </View>
              <View style={styles.rowCopy}>
                <Text style={styles.rowTitle}>{t('Taxibedrijf registreren')}</Text>
                <Text
                  style={styles.rowBody}
                  numberOfLines={1}
                  adjustsFontSizeToFit
                  {...fitLineFontProps}
                  minimumFontScale={0.75}
                >
                  {t('Sluit je aan bij het NEXA-netwerk.')}
                </Text>
              </View>
              <Ionicons name="chevron-forward" size={22} color={accent} />
            </Pressable>
          </NexaGlowCard>

          <View style={[styles.help, { paddingBottom: Math.max(12, insets.bottom) }]}>
            <Pressable
              onPress={() => void openHelp()}
              accessibilityRole="link"
              accessibilityLabel={t(
                'Hulp nodig? Stuur een e-mail naar info@nexasuite.nl'
              )}
              style={({ pressed }) => [styles.helpLink, pressed && styles.pressed]}
            >
              <Ionicons name="help-circle-outline" size={28} color={accent} />
              <Text style={styles.helpText}>{t('Hulp nodig?')}</Text>
            </Pressable>
          </View>
        </View>
      </ScrollView>
      </View>

      <AppModal visible={helpOpen} onRequestClose={() => setHelpOpen(false)}>
        <Text style={[styles.helpModalTitle, { color: colors.text }]}>
          {t('Hulp nodig?')}
        </Text>
        <Text style={[styles.helpModalBody, { color: colors.muted }]}>
          Er is geen mailapp beschikbaar. Stuur zelf een bericht naar {HELP_EMAIL} met als
          onderwerp “{HELP_SUBJECT}”.
        </Text>
        <Text style={[styles.helpModalAddress, { color: colors.text }]} selectable>
          {HELP_EMAIL}
        </Text>
        <GhostButton title={t('Sluiten')} onPress={() => setHelpOpen(false)} />
      </AppModal>
    </View>
  );
}

function makeStyles(light: boolean) {
  const ink = light ? theme.color.ink : '#ffffff';
  const muted = light ? theme.color.inkMuted : '#bfcee2';
  return StyleSheet.create({
    screen: {
      flex: 1,
    },
    foreground: {
      flex: 1,
      zIndex: 1,
    },
    scroll: {
      flex: 1,
      backgroundColor: 'transparent',
    },
    content: {
      paddingBottom: 28,
    },
    hero: {
      alignSelf: 'center',
    },
    heroCopy: {
      paddingTop: 8,
      paddingHorizontal: 20,
      paddingBottom: 20,
    },
    column: {
      width: '100%',
      maxWidth: 520,
      alignSelf: 'center',
      marginTop: 0,
      paddingHorizontal: 20,
    },
    title: {
      color: ink,
      fontSize: 28,
      lineHeight: 34,
      fontWeight: '700',
      marginBottom: 6,
    },
    lead: {
      color: muted,
      fontSize: 18,
      lineHeight: 24,
    },
    booking: {
      overflow: 'hidden',
      backgroundColor: '#064ab7',
      borderWidth: 1,
      borderColor: '#388bff',
      borderRadius: 24,
      marginBottom: 0,
      minHeight: 168,
    },
    /** Schaal op kaarthoogte zodat de hele taxi rechts in beeld blijft. */
    bookingArt: {
      position: 'absolute',
      top: 0,
      right: 0,
      height: '100%',
      aspectRatio: 1536 / 1024,
    },
    bookingCopy: {
      paddingHorizontal: 20,
      paddingTop: 16,
      paddingBottom: 16,
      maxWidth: '72%',
    },
    bookingTitle: {
      color: '#ffffff',
      fontSize: 24,
      lineHeight: 28,
      fontWeight: '700',
      marginTop: 8,
      marginBottom: 4,
    },
    bookingBody: {
      color: '#ffffff',
      fontSize: 14,
      lineHeight: 18,
      marginBottom: 14,
    },
    bookAction: {
      alignSelf: 'flex-start',
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-between',
      gap: 20,
      minHeight: 52,
      paddingHorizontal: 20,
      paddingVertical: 14,
      borderRadius: 14,
      backgroundColor: '#ffffff',
    },
    bookActionText: {
      color: '#071323',
      fontSize: 16,
      fontWeight: '700',
    },
    rowCard: {
      marginTop: 24,
    },
    row: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 14,
      minHeight: 116,
      padding: 20,
      backgroundColor: 'transparent',
    },
    tile: {
      width: 58,
      height: 58,
      borderRadius: 29,
      alignItems: 'center',
      justifyContent: 'center',
      backgroundColor: light ? '#E8F1FF' : '#162c4c',
    },
    rowCopy: {
      flex: 1,
      minWidth: 0,
    },
    rowTitle: {
      color: ink,
      fontSize: 20,
      lineHeight: 25,
      fontWeight: '700',
      marginBottom: 7,
    },
    rowBody: {
      color: muted,
      fontSize: 15,
      lineHeight: 20,
    },
    help: {
      marginTop: 28,
      alignItems: 'center',
    },
    helpLink: {
      minHeight: 48,
      flexDirection: 'row',
      alignItems: 'center',
      gap: 10,
    },
    helpText: {
      color: light ? '#1D4ED8' : '#80b8ff',
      fontSize: 17,
      fontWeight: '600',
    },
    helpModalTitle: {
      fontSize: 20,
      fontWeight: '700',
      marginBottom: 8,
    },
    helpModalBody: {
      fontSize: 15,
      lineHeight: 22,
      marginBottom: 12,
    },
    helpModalAddress: {
      fontSize: 16,
      fontWeight: '700',
      marginBottom: 16,
    },
    pressed: {
      opacity: 0.86,
    },
  });
}
