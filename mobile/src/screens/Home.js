import { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { get } from '../api';
import { daysAgo, money, monthStart, qty, shortMoney, today } from '../lib';
import { can, isOwner, set, useStore } from '../store';
import { C } from '../theme';
import { Badge, Card, Chip, Empty, HeaderButton, Icon, Line, Loading, Problem, Screen, Segments, T, useLoad } from '../ui';
import { Select } from '../form';

const RANGES = {
  today: ['আজ', () => [today(), today()]],
  yesterday: ['গতকাল', () => [daysAgo(1), daysAgo(1)]],
  week: ['7 দিন', () => [daysAgo(6), today()]],
  month: ['এই মাস', () => [monthStart(), today()]],
};
const MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
const ALERT_ROUTES = { '/transfers': 'Transfers', '/stock': 'StockPage', '/accounts': 'Accounts', '/dues': 'Dues' };

const Head = ({ title, action, onPress }) => (
  <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
    <T size={16} weight="700">{title}</T>
    {action ? <Pressable onPress={onPress} hitSlop={10}><T size={13} weight="600" color={C.teal}>{action}</T></Pressable> : null}
  </View>
);

function Kpi({ label, value, sub, subColor, icon, tone, onPress }) {
  return (
    <Card onPress={onPress} style={{ flexBasis: '48%', flexGrow: 1, gap: 2, padding: 12 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <Chip icon={icon} tone={tone} size={30} />
        <T size={12.5} color={C.muted} style={{ flex: 1 }}>{label}</T>
      </View>
      <T size={21} weight="700" numberOfLines={1} adjustsFontSizeToFit>{value}</T>
      <T size={11.5} color={subColor || C.muted} numberOfLines={1}>{sub}</T>
    </Card>
  );
}

function Trend({ days }) {
  const [width, setWidth] = useState(0);
  const peak = Math.max(1, ...days.flatMap((d) => [d.value, d.collected]));
  const path = (key) => days.map((d, i) => `${i ? 'L' : 'M'}${(i * width) / (days.length - 1)} ${110 - (Math.max(0, d[key]) / peak) * 100}`).join(' ');
  return (
    <View onLayout={(e) => setWidth(e.nativeEvent.layout.width)}>
      {width ? (
        <Svg width={width} height={116}>
          <Path d={`M0 10H${width}M0 60H${width}M0 110H${width}`} stroke="#EDF0F5" fill="none" />
          <Path d={`${path('value')} L${width} 110 L0 110Z`} fill="#E0F2F0" />
          <Path d={path('value')} stroke={C.tealMid} strokeWidth={2.5} fill="none" />
          <Path d={path('collected')} stroke={C.blue} strokeWidth={2} strokeDasharray="6 5" fill="none" />
        </Svg>
      ) : null}
      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
        {[0, 6, 13].map((i) => <T key={i} size={11} color={C.muted}>{days[i]?.label}</T>)}
      </View>
    </View>
  );
}

export default function Home({ navigation }) {
  const { user, app } = useStore();
  const [period, setPeriod] = useState('today');
  const [warehouse, setWarehouse] = useState('');
  const { data, error, reload } = useLoad(async () => {
    const [from, to] = RANGES[period][1]();
    const [dash, warehouses, alerts] = await Promise.all([
      get('dashboard', { from, to, warehouse_id: warehouse }, { quiet: true }),
      get('warehouses', {}, { quiet: true }),
      get('alerts', {}, { quiet: true }).catch(() => []),
    ]);
    return { ...dash, warehouses, alerts };
  }, [period, warehouse]);

  const go = (name, params) => () => navigation.navigate(name, params);
  const label = RANGES[period][0];
  const quick = [
    can('sell') && ['বিক্রি', 'cart-outline', 'teal', go('Sell')],
    can('purchase') && ['কেনা', 'truck-plus-outline', 'blue', go('Purchase')],
    (can('sell') || can('money')) && ['আদায়', 'cash-plus', 'green', go('Payments', { type: 'customer' })],
    (can('money') || can('reports')) && ['খরচ', 'receipt-text-outline', 'amber', go('Expenses')],
    ['স্টক', 'package-variant-closed', 'blue', go('Stock')],
    can('reports') && ['রিপোর্ট', 'chart-bar', 'teal', go('Reports')],
    (can('sell') || can('money') || can('reports')) && ['কাস্টমার', 'account-group-outline', 'amber', go('Parties', { type: 'customer' })],
    ['সেটিংস', 'cog-outline', 'gray', go('SettingsPage', { settings: true })],
  ].filter(Boolean);

  const c = data?.cards;
  let change = null;
  if (c) {
    const before = c.sales_previous;
    const versus = { today: 'গতকালের', yesterday: 'আগের দিনের', week: 'আগের 7 দিনের', month: 'আগের সমান সময়ের' }[period];
    const p = before ? Math.round(((c.sales - before) / before) * 100) : 0;
    change = before ? [`${p >= 0 ? '▲' : '▼'} ${versus} চেয়ে ${Math.abs(p)}% ${p >= 0 ? 'বেশি' : 'কম'}`, p >= 0 ? C.green : C.red] : [`${c.bills}টি বিল`, C.muted];
  }
  const goal = data?.month?.target ? { ...data.month, percent: Math.max(0, Math.round((data.month.sales / data.month.target) * 100)) } : null;
  const staffPeak = Math.max(1, ...(data?.staff || []).map((s) => s.total));

  return (
    <Screen
      title={app.shop_name || 'সার খাতা'}
      sub={`আসসালামু আলাইকুম, ${user.name}`}
      refresh={reload}
      actions={<HeaderButton label="সতর্কতা" icon="bell-outline" count={data?.alerts?.length || 0} onPress={go('Notices', { items: data?.alerts || [] })} />}
    >
      <Segments value={period} onChange={setPeriod} options={Object.entries(RANGES).map(([value, r]) => ({ value, label: r[0] }))} />
      {data?.warehouses?.length > 1 ? <Select value={warehouse} onChange={setWarehouse} options={[{ value: '', label: 'সব গুদাম' }, ...data.warehouses.map((w) => ({ value: w.id, label: w.name }))]} /> : null}
      {error ? <Problem error={error} retry={reload} /> : null}
      {!data && !error ? <Loading /> : null}

      {c ? (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
          <Kpi label={`${label} বিক্রি`} value={money(c.sales)} sub={change[0]} subColor={change[1]} icon="cart-outline" tone="teal" onPress={go('Sales')} />
          <Kpi label={`${label} আদায়`} value={money(c.collection)} sub={`নতুন বাকি ${money(c.due_new)}`} subColor={c.due_new > 0 ? C.amber : C.muted} icon="cash-multiple" tone="blue" onPress={go(can('sell') || can('money') ? 'Payments' : 'Sales', { type: 'customer' })} />
          <Kpi label="বকেয়া পাবেন" value={money(c.customer_due)} sub={`${data.due_count} জনের বাকি`} subColor={C.red} icon="account-clock-outline" tone="red" onPress={go('Dues')} />
          {c.profit !== undefined ? (
            <Kpi label={`${label} নিট লাভ`} value={money(c.profit)} sub="খরচ বাদে" subColor={c.profit < 0 ? C.red : C.muted} icon="trending-up" tone="green" onPress={go(can('reports') ? 'Reports' : 'Sales', { group: 'লাভ-ক্ষতি' })} />
          ) : (
            <Kpi label={`${label} বিল`} value={String(c.bills)} sub="টি" icon="receipt-text-outline" tone="gray" onPress={go('Sales')} />
          )}
        </View>
      ) : null}

      <Card style={{ flexDirection: 'row', flexWrap: 'wrap', paddingHorizontal: 4, rowGap: 12, gap: 0 }}>
        {quick.map(([name, icon, tone, onPress]) => (
          <Pressable key={name} onPress={onPress} accessibilityRole="button" style={({ pressed }) => ({ width: '25%', alignItems: 'center', gap: 5, opacity: pressed ? 0.6 : 1 })}>
            <Chip icon={icon} tone={tone} size={48} />
            <T size={12.5} weight="600">{name}</T>
          </Pressable>
        ))}
      </Card>

      {data ? (
        <>
          {data.pending_transfers ? (
            <Card onPress={go('Transfers')} style={{ backgroundColor: C.amberSoft, borderColor: '#F0DCA8' }}>
              <T weight="600" color={C.amber}>{data.pending_transfers}টি স্থানান্তর গ্রহণের অপেক্ষায় →</T>
            </Card>
          ) : null}

          <Card>
            <Head title="বকেয়া আদায়ের তাগাদা" action="সব দেখুন" onPress={go('Dues')} />
            {!data.reminders.length ? <Empty text="কোনো বাকি নেই" icon="check-circle-outline" /> : data.reminders.map((r) => (
              <View key={r.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 4 }}>
                <Pressable style={{ flex: 1 }} onPress={go('Party', { id: r.id })}>
                  <T weight="600">{r.name}</T>
                  <T size={12} color={C.muted}>{r.over ? 'বাকির সীমা পার' : r.old > 0 ? `${money(r.old)} 30 দিনের পুরনো` : r.mobile || 'বাকি আছে'}</T>
                </Pressable>
                <T weight="700" color={C.red}>{money(r.due)}</T>
                {r.mobile ? (
                  <Pressable accessibilityLabel={`${r.name}-কে ফোন করুন`} onPress={() => Linking.openURL(`tel:${r.mobile}`)} style={{ width: 36, height: 36, borderRadius: 18, backgroundColor: C.tealSoft, alignItems: 'center', justifyContent: 'center' }}>
                    <Icon name="phone" size={18} color={C.teal} />
                  </Pressable>
                ) : null}
              </View>
            ))}
          </Card>

          <Card onPress={go('Stock')}>
            <Head title="স্টক এক নজরে" action="সব দেখুন" onPress={go('Stock')} />
            {data.stock.map((w) => <Line key={w.name} label={w.name} value={`${qty(w.tons)} টন`} />)}
            {data.low.slice(0, 3).map((l, i) => (
              <View key={i} style={{ backgroundColor: C.redSoft, borderRadius: 9, padding: 8 }}>
                <T size={13} weight="600" color={C.red}>কম স্টক: {l[0]}, মাত্র {qty(l[1])} {l[3]}</T>
              </View>
            ))}
          </Card>

          {data.month ? (
            <Card onPress={isOwner() ? go('Targets') : undefined}>
              <Head title={`${MONTHS[Number(today().slice(5, 7)) - 1]} মাসের বিক্রি`} action={goal ? `${goal.percent}%` : isOwner() ? 'লক্ষ্য দিন' : null} onPress={go('Targets')} />
              {goal ? (
                <>
                  <View style={{ height: 12, borderRadius: 6, backgroundColor: C.line2, overflow: 'hidden' }}>
                    <View style={{ width: `${Math.min(100, goal.percent)}%`, height: '100%', backgroundColor: C.tealMid }} />
                  </View>
                  <T size={13} color={C.muted}>হয়েছে {shortMoney(goal.sales)} · লক্ষ্য {shortMoney(goal.target)} · বাকি {shortMoney(Math.max(0, goal.target - goal.sales))}</T>
                </>
              ) : <T color={C.muted}>এই মাসে বিক্রি {money(data.month.sales)}</T>}
            </Card>
          ) : null}

          <Card>
            <Head title="বিক্রি ও আদায়, শেষ 14 দিন" />
            <View style={{ flexDirection: 'row', gap: 14 }}>
              <T size={12} weight="700" color={C.tealMid}>━ বিক্রি</T>
              <T size={12} weight="700" color={C.blue}>┅ আদায়</T>
            </View>
            <Trend days={data.chart} />
          </Card>

          {data.top.length ? (
            <Card>
              <Head title={`${label} সবচেয়ে বেশি বিক্রি`} />
              {data.top.slice(0, 5).map((t) => <Line key={t.name} label={`${t.name} × ${t.qty}`} value={money(t.total)} />)}
            </Card>
          ) : null}

          {data.staff.length ? (
            <Card onPress={isOwner() ? go('Activity') : undefined}>
              <Head title="স্টাফের বিক্রি" />
              {data.staff.map((s) => (
                <View key={s.name} style={{ gap: 3 }}>
                  <Line label={s.name} value={money(s.total)} />
                  <View style={{ height: 6, borderRadius: 3, backgroundColor: C.line2 }}><View style={{ width: `${(s.total / staffPeak) * 100}%`, height: 6, borderRadius: 3, backgroundColor: C.blue }} /></View>
                </View>
              ))}
            </Card>
          ) : null}

          <Card>
            <Head title="সর্বশেষ বিল" action="সব দেখুন" onPress={go('Sales')} />
            {!data.recent.length ? <Empty text="এখনো কোনো বিল নেই" icon="receipt-text-outline" /> : data.recent.map((r) => (
              <Pressable key={r.id} onPress={go('Memo', { id: r.id })} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 5 }}>
                <Chip icon="receipt-text-outline" size={34} />
                <View style={{ flex: 1 }}>
                  <T weight="600">{r.customer}</T>
                  <T size={12} color={C.muted}>মেমো {r.id} · {r.time}</T>
                </View>
                <View style={{ alignItems: 'flex-end' }}>
                  <T weight="700">{money(r.total)}</T>
                  {r.status === 'void' ? <Badge text="বাতিল" /> : r.due > 0 ? <Badge tone="red" text={`বাকি ${money(r.due)}`} /> : <Badge tone="green" text="পরিশোধ" />}
                </View>
              </Pressable>
            ))}
          </Card>
        </>
      ) : null}
    </Screen>
  );
}

/** The bell: things that need attention, each one tappable. */
export function Notices({ navigation, route }) {
  const items = route.params?.items || [];
  return (
    <Screen title="সতর্কতা" navigation={navigation}>
      {!items.length ? <Empty text="এখন নজর দেওয়ার মতো কিছু নেই" icon="bell-check-outline" /> : items.map((a, i) => (
        <Card key={i} onPress={() => (a.to === '/dues' ? navigation.popTo('Tabs', { screen: 'Dues' }) : ALERT_ROUTES[a.to] && navigation.navigate(ALERT_ROUTES[a.to]))} style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
          <Chip icon="bell-ring-outline" tone="amber" size={36} />
          <T style={{ flex: 1 }}>{a.text}</T>
          <Icon name="chevron-right" color={C.muted} />
        </Card>
      ))}
    </Screen>
  );
}
