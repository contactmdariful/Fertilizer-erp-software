import { Pressable, View } from 'react-native';
import { post, signOut } from '../api';
import { MENU, SETTINGS, visible } from '../nav';
import { confirmAction, useStore } from '../store';
import { C } from '../theme';
import { Button, Card, Chip, Screen, T } from '../ui';

const TONES = ['teal', 'blue', 'amber', 'green', 'teal', 'gray', 'blue', 'amber'];

export default function Menu({ navigation, route }) {
  const { user, app } = useStore();
  const onlySettings = route.params?.settings;
  const groups = visible(onlySettings ? SETTINGS : [...MENU, ...SETTINGS]);
  const logout = async () => {
    if (!(await confirmAction('লগআউট করবেন?', 'আবার ঢুকতে মোবাইল নম্বর ও পাসওয়ার্ড লাগবে।', 'লগআউট'))) return;
    await post('logout', {}, { quiet: true }).catch(() => {});
    signOut();
  };
  return (
    <Screen title={onlySettings ? 'সেটিংস' : 'মেনু'} sub={app.shop_name} navigation={navigation}>
      <Card onPress={() => navigation.navigate('Profile')} style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
        <View style={{ width: 46, height: 46, borderRadius: 23, backgroundColor: C.navy, alignItems: 'center', justifyContent: 'center' }}>
          <T size={19} weight="700" color="#fff">{user.name.slice(0, 1)}</T>
        </View>
        <View style={{ flex: 1 }}>
          <T size={16} weight="700">{user.name}</T>
          <T size={12.5} color={C.muted}>{user.mobile} · {{ owner: 'মালিক', manager: 'ম্যানেজার', seller: 'বিক্রেতা' }[user.role]}</T>
        </View>
      </Card>
      {groups.map(([title, items], g) => (
        <View key={title} style={{ gap: 6 }}>
          <T size={13} weight="700" color={C.muted}>{title}</T>
          <Card style={{ flexDirection: 'row', flexWrap: 'wrap', paddingHorizontal: 4, gap: 0, rowGap: 14 }}>
            {items.map(([label, icon, screen, params]) => (
              <Pressable key={label} accessibilityRole="button" onPress={() => navigation.navigate(screen, params || {})} style={({ pressed }) => ({ width: '33.33%', alignItems: 'center', gap: 5, paddingHorizontal: 4, opacity: pressed ? 0.6 : 1 })}>
                <Chip icon={icon} tone={TONES[g % TONES.length]} size={46} />
                <T size={12} weight="600" style={{ textAlign: 'center', lineHeight: 17 }}>{label}</T>
              </Pressable>
            ))}
          </Card>
        </View>
      ))}
      <Button kind="danger" icon="logout" title="লগআউট" onPress={logout} />
    </Screen>
  );
}
