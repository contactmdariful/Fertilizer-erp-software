import { useCallback, useRef, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useFocusEffect } from '@react-navigation/native';
import { C, F } from './theme';
import { useStore } from './store';

export const Icon = ({ name, size = 20, color = C.ink }) => <MaterialCommunityIcons name={name} size={size} color={color} />;

/** All text goes through here so Bangla always uses the bundled font. */
export function T({ children, size = 15, weight = '400', color = C.ink, style, ...rest }) {
  return (
    <Text {...rest} style={[{ fontFamily: F[weight], fontSize: size, color }, style]}>
      {children}
    </Text>
  );
}

const TONES = { teal: [C.tealSoft, C.teal], blue: [C.blueSoft, '#1F5A99'], amber: [C.amberSoft, C.amber], red: [C.redSoft, '#A83A2C'], green: [C.greenSoft, C.green], gray: ['#EDF0F5', C.muted] };

export const Chip = ({ icon, tone = 'teal', size = 42 }) => (
  <View style={{ width: size, height: size, borderRadius: size * 0.3, backgroundColor: TONES[tone][0], alignItems: 'center', justifyContent: 'center' }}>
    <Icon name={icon} size={size * 0.52} color={TONES[tone][1]} />
  </View>
);

export const Badge = ({ text, tone = 'gray' }) => (
  <View style={{ backgroundColor: TONES[tone][0], borderRadius: 20, paddingHorizontal: 9, paddingVertical: 1, alignSelf: 'flex-start' }}>
    <T size={12} weight="600" color={TONES[tone][1]}>{text}</T>
  </View>
);

export const Card = ({ children, style, onPress }) =>
  onPress ? (
    <Pressable onPress={onPress} style={({ pressed }) => [s.card, style, pressed && s.pressed]}>{children}</Pressable>
  ) : (
    <View style={[s.card, style]}>{children}</View>
  );

export function Button({ title, onPress, kind = 'primary', icon, small, disabled, busy, style }) {
  const look = {
    primary: [C.teal, '#fff', C.teal],
    plain: ['#fff', C.ink, C.border],
    soft: [C.tealSoft, C.teal, C.tealSoft],
    danger: ['#fff', C.red, '#EBB9B2'],
  }[kind];
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      disabled={disabled || busy}
      style={({ pressed }) => [s.button, small && s.buttonSmall, { backgroundColor: look[0], borderColor: look[2] }, (disabled || busy) && { opacity: 0.45 }, pressed && s.pressed, style]}
    >
      {busy ? <ActivityIndicator color={look[1]} /> : icon ? <Icon name={icon} size={small ? 16 : 20} color={look[1]} /> : null}
      <T weight="600" size={small ? 13 : 16} color={look[1]} style={{ textAlign: 'center', flexShrink: 1 }}>{title}</T>
    </Pressable>
  );
}

export function Input({ value, onChangeText, label, money, numeric, style, inputStyle, error, right, ...rest }) {
  const [focus, setFocus] = useState(false);
  return (
    <View style={style}>
      {label ? <T size={13} weight="600" color={C.muted2} style={{ marginBottom: 3 }}>{label}</T> : null}
      <View style={[s.input, focus && { borderColor: C.teal }, error && { borderColor: C.red }]}>
        <TextInput
          value={value === null || value === undefined ? '' : String(value)}
          onChangeText={onChangeText}
          onFocus={() => setFocus(true)}
          onBlur={() => setFocus(false)}
          keyboardType={money || numeric ? 'decimal-pad' : rest.keyboardType}
          placeholderTextColor="#8A97AD"
          accessibilityLabel={rest.accessibilityLabel || label || rest.placeholder}
          {...rest}
          style={[s.inputText, rest.multiline && { minHeight: 76, textAlignVertical: 'top' }, inputStyle]}
        />
        {right}
      </View>
    </View>
  );
}

export const Toggle = ({ label, value, onChange, sub }) => (
  <Pressable accessibilityRole="switch" accessibilityState={{ checked: !!value }} onPress={() => onChange(!value)} style={s.toggle}>
    <View style={{ flex: 1 }}>
      <T weight="500">{label}</T>
      {sub ? <T size={12} color={C.muted}>{sub}</T> : null}
    </View>
    <View style={[s.track, value && { backgroundColor: C.teal }]}>
      <View style={[s.knob, value && { alignSelf: 'flex-end' }]} />
    </View>
  </Pressable>
);

export const Segments = ({ options, value, onChange, style }) => (
  <ScrollView horizontal showsHorizontalScrollIndicator={false} style={[{ flexGrow: 0 }, style]} contentContainerStyle={{ gap: 6 }}>
    {options.map((o) => (
      <Pressable key={String(o.value)} onPress={() => onChange(o.value)} style={[s.segment, value === o.value && { backgroundColor: C.teal, borderColor: C.teal }]}>
        <T size={13} weight="600" color={value === o.value ? '#fff' : C.muted2}>{o.label}</T>
      </Pressable>
    ))}
  </ScrollView>
);

export const Line = ({ label, value, strong, color, size }) => (
  <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 12, paddingVertical: 3 }}>
    <T color={strong ? C.ink : C.muted} weight={strong ? '700' : '400'} size={size || (strong ? 17 : 14)} style={{ flexShrink: 1 }}>{label}</T>
    <T weight={strong ? '700' : '600'} color={color || C.ink} size={size || (strong ? 19 : 15)}>{value}</T>
  </View>
);

/** A row in a list: icon, two lines of text, amount on the right. */
export function Row({ icon, tone, title, sub, value, valueColor, note, noteTone, onPress, off, children }) {
  return (
    <Card onPress={onPress} style={[{ paddingVertical: 10 }, off && { opacity: 0.55 }]}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
        {icon ? <Chip icon={icon} tone={tone} size={38} /> : null}
        <View style={{ flex: 1 }}>
          <T weight="600">{title}</T>
          {sub ? <T size={12.5} color={C.muted}>{sub}</T> : null}
        </View>
        {value !== undefined || note ? (
          <View style={{ alignItems: 'flex-end', gap: 2 }}>
            {value !== undefined ? <T weight="700" color={valueColor}>{value}</T> : null}
            {note ? <Badge text={note} tone={noteTone} /> : null}
          </View>
        ) : null}
      </View>
      {children}
    </Card>
  );
}

export const Empty = ({ text, icon = 'tray' }) => (
  <View style={{ alignItems: 'center', padding: 28, gap: 8 }}>
    <Icon name={icon} size={34} color="#A9B5C9" />
    <T color={C.muted} style={{ textAlign: 'center' }}>{text}</T>
  </View>
);
export const Loading = () => <ActivityIndicator size="large" color={C.teal} style={{ padding: 40 }} />;

/** Page chrome: a teal header with back button, then a scrolling body. */
export function Screen({ title, sub, navigation, actions, children, footer, refresh, scroll = true }) {
  const insets = useSafeAreaInsets();
  const back = navigation?.getState?.()?.type !== 'tab' && navigation?.canGoBack?.();
  return (
    <KeyboardAvoidingView behavior="padding" style={{ flex: 1, backgroundColor: C.bg }}>
      <View style={[s.header, { paddingTop: insets.top + 10 }]}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
          {back ? (
            <Pressable accessibilityLabel="পেছনে" onPress={() => navigation.goBack()} hitSlop={10} style={s.headerButton}>
              <Icon name="arrow-left" size={22} color="#fff" />
            </Pressable>
          ) : null}
          <View style={{ flex: 1 }}>
            <T size={19} weight="700" color="#fff" numberOfLines={1}>{title}</T>
            {sub ? <T size={12.5} color="#CDEBE9" numberOfLines={1}>{sub}</T> : null}
          </View>
          {actions}
        </View>
      </View>
      {scroll ? (
        <ScrollView
          contentContainerStyle={s.body}
          keyboardShouldPersistTaps="handled"
          refreshControl={refresh ? <RefreshControl refreshing={false} onRefresh={refresh} colors={[C.teal]} /> : undefined}
        >
          {children}
        </ScrollView>
      ) : (
        <View style={{ flex: 1 }}>{children}</View>
      )}
      {footer ? <View style={s.footer}>{footer}</View> : null}
    </KeyboardAvoidingView>
  );
}

export const HeaderButton = ({ icon, onPress, label, count }) => (
  <Pressable accessibilityLabel={label} onPress={onPress} hitSlop={6} style={s.headerButton}>
    <Icon name={icon} size={21} color="#fff" />
    {count ? (
      <View style={s.count}><T size={10} weight="700" color="#fff">{count}</T></View>
    ) : null}
  </Pressable>
);

export function Toast() {
  const { toast } = useStore();
  const insets = useSafeAreaInsets();
  if (!toast) return null;
  return (
    <View pointerEvents="none" style={[s.toast, { top: insets.top + 8, backgroundColor: toast.bad ? C.red : C.navy }]}>
      <Icon name={toast.bad ? 'alert-circle-outline' : 'check-circle-outline'} color="#fff" />
      <T color="#fff" weight="500" style={{ flexShrink: 1 }}>{toast.text}</T>
    </View>
  );
}

/** Slides up from the bottom; used for every popup so they all behave the same. */
export function Sheet({ title, onClose, children, footer, full }) {
  const insets = useSafeAreaInsets();
  return (
    <Modal transparent visible animationType="slide" onRequestClose={onClose} statusBarTranslucent navigationBarTranslucent>
      <Keyboard>
        <Pressable accessibilityLabel="বন্ধ করুন" style={{ flex: 1, minHeight: insets.top + 24 }} onPress={onClose} />
        <View style={[s.sheet, full && { height: '88%' }, { paddingBottom: insets.bottom + 10 }]}>
          <View style={{ flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingBottom: 8 }}>
            <T size={18} weight="700" style={{ flex: 1 }}>{title}</T>
            <Pressable accessibilityLabel="বন্ধ" onPress={onClose} hitSlop={10}><Icon name="close" size={24} color={C.muted} /></Pressable>
          </View>
          <ScrollView style={{ flexGrow: full ? 1 : 0, flexShrink: 1 }} contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: 12, gap: 10 }} keyboardShouldPersistTaps="handled">
            {children}
          </ScrollView>
          {footer ? <View style={{ paddingHorizontal: 16, gap: 8 }}>{footer}</View> : null}
        </View>
      </Keyboard>
      <Toast />
    </Modal>
  );
}

/** Keeps inputs above the on-screen keyboard. */
export function Keyboard({ children }) {
  return (
    <KeyboardAvoidingView behavior="padding" style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(12,35,65,0.45)' }}>
      {children}
    </KeyboardAvoidingView>
  );
}

/** Fetch on every visit to the screen, and again whenever `deps` change. */
export function useLoad(fn, deps = []) {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const ticket = useRef(0);
  const reload = useCallback(async () => {
    const mine = ++ticket.current;
    setError('');
    try {
      const result = await fn();
      if (mine === ticket.current) setData(result);
    } catch (e) {
      if (mine === ticket.current) setError(e.message || 'তথ্য আনা গেল না');
      if (!e.handled) console.warn(e);
    }
  }, deps);
  useFocusEffect(useCallback(() => { reload(); }, [reload]));
  return { data, error, reload, setData };
}

export const Problem = ({ error, retry }) => (
  <Card style={{ alignItems: 'center', gap: 10 }}>
    <Icon name="wifi-alert" size={30} color={C.red} />
    <T color={C.red} style={{ textAlign: 'center' }}>{error}</T>
    <Button small kind="plain" title="আবার চেষ্টা" onPress={retry} />
  </Card>
);

const s = StyleSheet.create({
  card: { backgroundColor: C.card, borderRadius: 14, padding: 14, borderWidth: 1, borderColor: C.line2, gap: 6 },
  pressed: { opacity: 0.7 },
  button: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 7, borderRadius: 11, borderWidth: 1, minHeight: 48, paddingHorizontal: 16 },
  buttonSmall: { minHeight: 34, paddingHorizontal: 11, borderRadius: 9, gap: 5 },
  input: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderWidth: 1.3, borderColor: C.border, borderRadius: 10, paddingHorizontal: 11 },
  inputText: { flex: 1, fontFamily: F['500'], fontSize: 16, color: C.ink, minHeight: 44, paddingVertical: 8, minWidth: 0 },
  toggle: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 42 },
  track: { width: 46, height: 26, borderRadius: 13, backgroundColor: '#C3CCDB', padding: 3 },
  knob: { width: 20, height: 20, borderRadius: 10, backgroundColor: '#fff' },
  segment: { paddingHorizontal: 14, paddingVertical: 6, borderRadius: 20, borderWidth: 1, borderColor: C.border, backgroundColor: '#fff' },
  header: { backgroundColor: C.teal, paddingHorizontal: 14, paddingBottom: 12 },
  headerButton: { width: 38, height: 38, borderRadius: 12, backgroundColor: 'rgba(255,255,255,0.14)', alignItems: 'center', justifyContent: 'center' },
  count: { position: 'absolute', top: -3, right: -3, minWidth: 17, height: 17, borderRadius: 9, backgroundColor: '#D9534A', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 3 },
  body: { padding: 12, gap: 10, paddingBottom: 28 },
  footer: { padding: 12, backgroundColor: '#fff', borderTopWidth: 1, borderColor: C.line2, gap: 8 },
  toast: { position: 'absolute', left: 14, right: 14, borderRadius: 12, padding: 12, flexDirection: 'row', gap: 9, alignItems: 'center', elevation: 6 },
  sheet: { backgroundColor: C.bg, borderTopLeftRadius: 20, borderTopRightRadius: 20, paddingTop: 14, maxHeight: '92%' },
});
