import { useEffect } from 'react';
import { View } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import { useFonts, HindSiliguri_400Regular, HindSiliguri_500Medium, HindSiliguri_600SemiBold, HindSiliguri_700Bold } from '@expo-google-fonts/hind-siliguri';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { NavigationContainer, DefaultTheme } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { SafeAreaProvider, useSafeAreaInsets } from 'react-native-safe-area-context';

import { loadMe, signOut } from './src/api';
import { disk, secret } from './src/device';
import { FormHost } from './src/form';
import { can, set, state, useStore } from './src/store';
import { C, F } from './src/theme';
import { Button, Icon, Loading, T, Toast } from './src/ui';
import Login from './src/screens/Login';
import Home, { Notices } from './src/screens/Home';
import Sell from './src/screens/Sell';
import Menu from './src/screens/Menu';
import Memo from './src/screens/Memo';
import Purchase from './src/screens/Purchase';
import { Held, PurchaseReturns, PurchaseView, Purchases, SaleReturns, Sales } from './src/screens/Records';
import { Dues, Parties, Party, Payments } from './src/screens/Parties';
import { ProductEdit, Products, Stock, StockOps, TransferNew, Transfers } from './src/screens/Stock';
import { Accounts, Closing, Expenses, Ledger } from './src/screens/Money';
import { Report, Reports } from './src/screens/Reports';
import { Activity, Backup, Profile, Shop, SmsApi, SmsLog, SmsRules, SmsSend, Staff, Targets, Warehouses } from './src/screens/Settings';

const Stack = createNativeStackNavigator();
const Tab = createBottomTabNavigator();
const theme = { ...DefaultTheme, colors: { ...DefaultTheme.colors, background: C.bg, primary: C.teal } };

const TABS = {
  Home: ['হোম', 'home-variant', 'home-variant-outline'],
  Sell: ['বিক্রি', 'cart', 'cart-outline'],
  Stock: ['স্টক', 'package-variant', 'package-variant-closed'],
  Dues: ['বকেয়া', 'account-clock', 'account-clock-outline'],
  Menu: ['মেনু', 'view-grid', 'view-grid-outline'],
};

function Tabs() {
  const insets = useSafeAreaInsets();
  const { user } = useStore();
  return (
    <Tab.Navigator
      backBehavior="firstRoute"
      screenOptions={({ route }) => ({
        headerShown: false,
        tabBarHideOnKeyboard: true,
        tabBarActiveTintColor: C.teal,
        tabBarInactiveTintColor: C.muted,
        tabBarStyle: { height: 70 + insets.bottom, paddingTop: 5, paddingBottom: insets.bottom + 3 },
        tabBarLabelStyle: { fontFamily: F['600'], fontSize: 12, lineHeight: 19 },
        tabBarLabel: TABS[route.name][0],
        tabBarAccessibilityLabel: TABS[route.name][0],
        tabBarIcon: ({ focused, color }) => <Icon name={TABS[route.name][focused ? 1 : 2]} size={25} color={color} />,
      })}
    >
      <Tab.Screen name="Home" component={Home} />
      {user.permissions.includes('sell') ? <Tab.Screen name="Sell" component={Sell} /> : null}
      <Tab.Screen name="Stock" component={Stock} />
      {can('sell') || can('money') || can('reports') || can('purchase') ? <Tab.Screen name="Dues" component={Dues} /> : null}
      <Tab.Screen name="Menu" component={Menu} />
    </Tab.Navigator>
  );
}

const SCREENS = {
  Notices, Memo, Purchase, Sales, SaleReturns, Held, Purchases, PurchaseView, PurchaseReturns, Parties, Party, Payments,
  Stock, Transfers, TransferNew, StockOps, Products, ProductEdit, Accounts, Ledger, Expenses, Closing, Reports, Report,
  Shop, Targets, Warehouses, Staff, Activity, Profile, Backup, SmsApi, SmsRules, SmsSend, SmsLog, Menu,
};
// these names are also tabs; pushed on top of the tabs they need their own names
const PUSHED = { Stock: 'StockPage', Menu: 'SettingsPage' };

/** Restore the saved login, then fetch who this is. */
async function start() {
  set({ offline: false, ready: false });
  state.token = (await secret.get('token').catch(() => '')) || '';
  state.warehouse = disk.read('warehouse') || 0;
  if (state.token) {
    try {
      await loadMe({ quiet: true });
    } catch (e) {
      if (e.status !== 401) return set({ offline: true, ready: true });
    }
  }
  set({ ready: true });
}

function Root() {
  const { ready, offline, token, user, warehouse } = useStore();
  useEffect(() => { start(); }, []);
  useEffect(() => { if (warehouse) disk.write('warehouse', warehouse); }, [warehouse]);

  if (!ready) return <View style={{ flex: 1, justifyContent: 'center' }}><Loading /></View>;
  if (offline) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', padding: 24, gap: 14 }}>
        <View style={{ alignItems: 'center' }}><Icon name="wifi-off" size={56} color={C.muted} /></View>
        <T size={17} weight="600" style={{ textAlign: 'center' }}>সার্ভারের সাথে সংযোগ হচ্ছে না। ইন্টারনেট চালু আছে কি না দেখুন।</T>
        <Button title="আবার চেষ্টা করুন" onPress={start} />
        <Button kind="plain" title="অন্য নম্বরে লগইন" onPress={() => { signOut(); set({ offline: false }); }} />
      </View>
    );
  }
  if (!token || !user) return <Login />;
  if (user.must_change_password) {
    return (
      <NavigationContainer theme={theme} documentTitle={{ enabled: false }}>
        <Stack.Navigator screenOptions={{ headerShown: false }}>
          <Stack.Screen name="Password" component={Profile} />
        </Stack.Navigator>
        <FormHost />
        <Toast />
      </NavigationContainer>
    );
  }
  return (
    <NavigationContainer theme={theme} documentTitle={{ enabled: false }}>
      <Stack.Navigator screenOptions={{ headerShown: false, animation: 'slide_from_right' }}>
        <Stack.Screen name="Tabs" component={Tabs} />
        {Object.entries(SCREENS).map(([name, component]) => <Stack.Screen key={name} name={PUSHED[name] || name} component={component} />)}
      </Stack.Navigator>
      <FormHost />
      <Toast />
    </NavigationContainer>
  );
}

export default function App() {
  const [loaded, failed] = useFonts({ HindSiliguri_400Regular, HindSiliguri_500Medium, HindSiliguri_600SemiBold, HindSiliguri_700Bold, ...MaterialCommunityIcons.font });
  if (!loaded && !failed) return null;
  return (
    <SafeAreaProvider>
      <StatusBar style="light" />
      <Root />
    </SafeAreaProvider>
  );
}
