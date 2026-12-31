// New sale in four steps: who, what, check, money. Same rules as the web POS.
import { useCallback, useEffect, useMemo, useState } from 'react';
import { BackHandler, Pressable, View } from 'react-native';
import { useFocusEffect, useIsFocused } from '@react-navigation/native';
import { del, get, post } from '../api';
import { disk } from '../device';
import { latin, money, num, qty, round, today, unit, uuid } from '../lib';
import { can, confirmAction, isOwner, openForm, set, state, toast, useStore } from '../store';
import { C } from '../theme';
import { Badge, Button, Card, Chip, Empty, HeaderButton, Icon, Input, Line, Loading, Problem, Screen, Sheet, T, Toggle, useLoad } from '../ui';
import { DateField, PartyPicker, Select } from '../form';

const fresh = () => ({ uuid: uuid(), party: null, items: [], discount: '', extra: '', payments: [], note: '', sms: true, held_id: null, wholesale: false, date: today(), toDue: true, warehouse: 0 });
const STEPS = ['কাস্টমার', 'পণ্য', 'যাচাই', 'টাকা'];
const draftName = () => `cart-${state.user.id}`;
export const loadDraft = (data) => disk.write(draftName(), data);

const Stepper = ({ value, onMinus, onPlus, onChange }) => (
  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
    <Pressable accessibilityLabel="কমান" onPress={onMinus} style={sq}><Icon name="minus" color={C.teal} /></Pressable>
    <Input value={value} numeric accessibilityLabel="পরিমাণ" onChangeText={onChange} style={{ width: 66 }} inputStyle={{ textAlign: 'center' }} />
    <Pressable accessibilityLabel="বাড়ান" onPress={onPlus} style={[sq, { backgroundColor: C.teal }]}><Icon name="plus" color="#fff" /></Pressable>
  </View>
);
const sq = { width: 42, height: 42, borderRadius: 11, backgroundColor: C.tealSoft, alignItems: 'center', justifyContent: 'center' };

export default function Sell({ navigation }) {
  const { user, app, warehouse } = useStore();
  const [bill, setBill] = useState(() => ({ ...fresh(), ...disk.read(draftName()), date: today() }));
  const [step, setStep] = useState(1);
  const [q, setQ] = useState('');
  const [saving, setSaving] = useState(false);
  const [done, setDone] = useState(null);
  const focused = useIsFocused();
  const change = (patch) => setBill((b) => ({ ...b, ...(typeof patch === 'function' ? patch(b) : patch) }));

  useEffect(() => disk.write(draftName(), bill), [bill]);

  const { data, error, reload } = useLoad(async () => {
    // a held or copied bill may have been written while we were away
    const draft = disk.read(draftName());
    if (draft) setBill((b) => (draft.uuid === b.uuid ? b : { ...fresh(), ...draft, date: today() }));
    const [variants, accounts, warehouses] = await Promise.all([get('variants', {}, { quiet: true }), get('accounts', {}, { quiet: true }), get('warehouses', {}, { quiet: true })]);
    const party = draft?.party ? await get(`parties/${draft.party.id}`, {}, { quiet: true }).then((r) => r.party).catch(() => null) : null;
    if (party) setBill((b) => (b.party?.id === party.id ? { ...b, party } : b));
    return { variants, accounts: accounts.filter((a) => a.active), warehouses: warehouses.filter((w) => w.active && user.warehouse_ids.includes(w.id)) };
  }, []);

  const variants = data?.variants || [];
  const accounts = data?.accounts || [];
  const warehouses = data?.warehouses || [];
  const place = warehouses.some((w) => w.id === warehouse) ? warehouse : warehouses[0]?.id || 0;
  useEffect(() => { if (place && place !== warehouse) set({ warehouse: place }); }, [place]);

  const stockOf = (v) => v?.stock[place] || 0;
  const byId = useMemo(() => new Map(variants.map((v) => [v.id, v])), [data]);
  const listPrice = (v) => (bill.wholesale && v.wholesale_price > 0 ? v.wholesale_price : v.sale_price);
  // prices and stock are always read fresh, never from a saved draft
  const lines = bill.items.filter((l) => !data || byId.has(l.variant_id)).map((l) => {
    const v = byId.get(l.variant_id);
    const price = !v || (l.typed && can('price_change')) ? l.price : listPrice(v);
    const amount = l.kind === 'loose' && l.byMoney ? l.amount : '';
    const quantity = amount !== '' && num(price) > 0 ? Math.floor((num(amount) / num(price)) * 1000 + 1e-6) / 1000 : l.qty;
    return { ...l, price, qty: quantity, stock: stockOf(v), total: round(num(quantity) * num(price)) };
  });

  const subtotal = round(lines.reduce((s, l) => s + l.total, 0));
  const total = round(subtotal - num(bill.discount) + num(bill.extra));
  const cash = accounts[0]?.id;
  // a walk-in buyer cannot owe, so with nothing typed the whole bill is taken as cash
  const tendered = bill.party || bill.payments.length || !cash ? bill.payments : [{ account_id: cash, amount: total }];
  const given = round(tendered.reduce((s, p) => s + num(p.amount), 0));
  const due = round(Math.max(0, total - given));
  const over = round(Math.max(0, given - total));
  const toOldDue = bill.party && bill.toDue ? Math.min(over, Math.max(0, bill.party.balance)) : 0;
  const giveBack = round(over - toOldDue);

  const short = lines.find((l) => num(l.qty) > l.stock);
  const problem = !lines.length ? 'পণ্য যোগ করুন'
    : lines.some((l) => !(num(l.qty) > 0)) ? 'পরিমাণ দিন'
    : short ? `${short.name}: গুদামে আছে ${qty(short.stock)} ${unit(short.kind)}`
    : total < 0 ? 'ছাড় বেশি হয়ে গেছে'
    : due > 0 && !bill.party ? 'বাকি রাখতে কাস্টমার বাছুন'
    : due > 0 && !can('credit_sale') ? 'বাকিতে বিক্রির অনুমতি নেই'
    : due > 0 && bill.party?.credit_limit && !isOwner() && bill.party.balance + due > bill.party.credit_limit ? 'কাস্টমারের বাকির সীমা পেরিয়ে যাচ্ছে'
    : '';

  const setLine = (id, patch) => change((b) => ({ items: b.items.map((l) => (l.variant_id === id ? { ...l, ...patch } : l)) }));
  const drop = (id) => change((b) => ({ items: b.items.filter((l) => l.variant_id !== id) }));
  function add(v) {
    if (stockOf(v) <= 0) {
      const other = warehouses.filter((w) => v.stock[w.id] > 0).map((w) => `${w.name}: ${qty(v.stock[w.id])}`);
      return toast(other.length ? `এই গুদামে নেই। আছে — ${other.join(', ')}` : 'স্টকে নেই', true);
    }
    const line = bill.items.find((l) => l.variant_id === v.id);
    if (line) {
      if (line.kind === 'pack') setLine(v.id, { qty: Math.min(num(line.qty) + 1, stockOf(v)) });
    } else {
      change((b) => ({ items: [...b.items, { variant_id: v.id, name: `${v.product} · ${v.label}`, kind: v.kind, qty: v.kind === 'pack' ? 1 : '', amount: '', price: listPrice(v) }] }));
    }
  }
  const stepQty = (l, by) => {
    const next = num(l.qty) + by;
    if (next <= 0) drop(l.variant_id);
    else setLine(l.variant_id, { qty: Math.min(next, l.stock), byMoney: false });
  };

  const goTo = (n) => {
    if (n > 2 && !lines.length) return toast('আগে পণ্য যোগ করুন', true);
    setStep(Math.min(4, Math.max(1, n)));
  };
  // the phone's back button walks back through the steps
  useFocusEffect(useCallback(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      if (step > 1) { setStep(step - 1); return true; }
      return false;
    });
    return () => sub.remove();
  }, [step]));
  useEffect(() => { if (!lines.length && step > 2) setStep(2); }, [lines.length, step]);

  const reset = () => { const next = fresh(); disk.write(draftName(), next); setBill(next); setStep(1); setQ(''); };

  /** Split what was handed over into "for this bill", "for old due" and change. */
  function payload() {
    let left = total;
    let extra = toOldDue;
    const extras = [];
    const payments = [];
    for (const p of tendered) {
      const amount = num(p.amount);
      const use = round(Math.min(amount, Math.max(0, left)));
      left = round(left - use);
      if (use > 0) payments.push({ account_id: p.account_id, amount: use });
      const more = round(Math.min(amount - use, extra));
      if (more > 0) {
        extras.push({ account_id: p.account_id, amount: more });
        extra = round(extra - more);
      }
    }
    return {
      uuid: bill.uuid, warehouse_id: place, party_id: bill.party?.id, date: bill.date,
      items: lines.map((l) => ({ variant_id: l.variant_id, qty: num(l.qty), price: num(l.price) })),
      discount: num(bill.discount), extra: num(bill.extra), payments, note: bill.note, sms: bill.sms, held_id: bill.held_id,
      extra_collections: extras,
    };
  }

  async function save() {
    if (saving) return;
    if (problem) return toast(problem, true);
    setSaving(true);
    try {
      const res = await post('sales', payload());
      setDone({ id: res.id, total, due, change: giveBack });
      reset();
      reload();
    } catch (e) {
      if (e.status && e.status < 500) change({ uuid: uuid() }); // rejected, nothing was written
      if (!e.handled) throw e;
      reload();
    } finally {
      setSaving(false);
    }
  }

  async function hold() {
    if (!lines.length) return toast('আগে পণ্য যোগ করুন', true);
    const saved = await openForm({
      title: 'বিল হোল্ড করুন',
      fields: [{ key: 'label', label: 'চেনার জন্য নাম', required: true }],
      model: { label: bill.party?.name || `বিল ${lines.length} পণ্য` },
      ok: 'হোল্ড করুন',
      submit: async (m) => {
        await post('held', { warehouse_id: place, label: m.label, data: { ...bill, items: lines, held_id: null } });
        // a resumed bill that is held again replaces its old entry
        if (bill.held_id) await del(`held/${bill.held_id}`, { quiet: true }).catch(() => {});
      },
    });
    if (saved) reset();
  }
  const clear = async () => (await confirmAction('বিল খালি করবেন?', 'এই বিলের সব পণ্য মুছে যাবে।')) && reset();

  const words = q.trim().toLowerCase().split(/\s+/);
  const shown = variants.filter((v) => words.every((w) => `${v.product} ${v.brand || ''} ${v.label}`.toLowerCase().includes(w)));
  const count = (id) => lines.find((l) => l.variant_id === id);

  const footer = (
    <>
      {lines.length && step < 4 ? <Line label={`${lines.length}টি পণ্য`} value={money(total)} strong size={17} /> : null}
      {step === 4 && problem ? <T color={C.red} weight="600">{problem}</T> : null}
      <View style={{ flexDirection: 'row', gap: 8 }}>
        {step > 1 ? <Button kind="plain" title="পেছনে" style={{ flex: 1 }} onPress={() => setStep(step - 1)} /> : null}
        {step < 4 ? <Button title={['পণ্য বাছুন', 'মিলিয়ে দেখুন', 'টাকা নিন'][step - 1]} icon="arrow-right" style={{ flex: 2 }} onPress={() => goTo(step + 1)} />
          : <Button title={`বিক্রি সেভ করুন · ${money(total)}`} icon="check" style={{ flex: 2.4 }} busy={saving} disabled={!!problem} onPress={save} />}
      </View>
    </>
  );

  return (
    <Screen
      title="নতুন বিক্রি"
      sub={warehouses.find((w) => w.id === place)?.name}
      navigation={navigation}
      footer={data ? footer : null}
      actions={<>
        <HeaderButton label="হোল্ড করা বিল" icon="tray-full" onPress={() => navigation.navigate('Held')} />
        <HeaderButton label="বিক্রির তালিকা" icon="format-list-bulleted" onPress={() => navigation.navigate('Sales')} />
      </>}
    >
      <View style={{ flexDirection: 'row', gap: 5 }}>
        {STEPS.map((name, i) => (
          <Pressable key={name} accessibilityRole="button" onPress={() => goTo(i + 1)} style={{ flex: 1, gap: 4 }}>
            <View style={{ height: 5, borderRadius: 3, backgroundColor: step >= i + 1 ? C.teal : '#D3DAE7' }} />
            <T size={12} weight={step === i + 1 ? '700' : '500'} color={step === i + 1 ? C.teal : C.muted} style={{ textAlign: 'center' }}>{i + 1}. {name}</T>
          </Pressable>
        ))}
      </View>
      {error ? <Problem error={error} retry={reload} /> : null}
      {!data && !error ? <Loading /> : null}
      {data && !user.warehouse_ids.length ? <Card style={{ backgroundColor: C.amberSoft }}><T color={C.amber}>আপনাকে কোনো গুদাম দেওয়া হয়নি। মালিককে বলুন স্টাফ তালিকা থেকে গুদাম বেছে দিতে।</T></Card> : null}

      {data && step === 1 ? (
        <>
          <T size={17} weight="700">কাস্টমার কে?</T>
          <PartyPicker value={bill.party} onChange={(party) => change({ party, payments: [] })} />
          {!bill.party ? (
            <Card onPress={() => goTo(2)} style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
              <Chip icon="account-cash-outline" />
              <View style={{ flex: 1 }}>
                <T weight="700">নগদ কাস্টমার</T>
                <T size={12.5} color={C.muted}>নাম ছাড়া বিক্রি, পুরো টাকা নগদ</T>
              </View>
              <Icon name="chevron-right" color={C.muted} />
            </Card>
          ) : null}
          {warehouses.length > 1 ? <Select label="কোন গুদাম থেকে" value={place} onChange={(id) => set({ warehouse: id })} options={warehouses.map((w) => ({ value: w.id, label: w.name }))} /> : null}
          <Toggle label="পাইকারি দামে বিক্রি" value={bill.wholesale} onChange={(wholesale) => change((b) => ({ wholesale, items: b.items.map((l) => ({ ...l, typed: false })) }))} />
        </>
      ) : null}

      {data && step === 2 ? (
        <>
          <T size={17} weight="700">কোন সার?</T>
          <Input placeholder="পণ্য খুঁজুন" value={q} onChangeText={setQ} right={q ? <Pressable accessibilityLabel="মুছুন" onPress={() => setQ('')} hitSlop={10}><Icon name="close" color={C.muted} /></Pressable> : <Icon name="magnify" color={C.muted} />} />
          {!variants.length ? <Empty text="কোনো পণ্য নেই। আগে পণ্য যোগ করুন।" /> : null}
          {shown.map((v) => {
            const line = count(v.id);
            const have = stockOf(v);
            return (
              <Card key={v.id} onPress={() => !line && add(v)} style={[{ paddingVertical: 10 }, line && { borderColor: C.teal, borderWidth: 1.5 }, have <= 0 && { opacity: 0.55 }]}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                  <Chip icon={v.kind === 'loose' ? 'scale' : 'sack'} tone={v.kind === 'loose' ? 'amber' : 'teal'} size={40} />
                  <View style={{ flex: 1 }}>
                    <T weight="600">{v.product} · {v.label}</T>
                    <T size={12.5} color={have > 0 ? C.muted : C.red}><T size={14} weight="700">{money(listPrice(v))}</T>{v.kind === 'loose' ? '/কেজি' : ''} · স্টক {qty(have)} {unit(v.kind)}</T>
                  </View>
                  {!line ? <View style={sq}><Icon name="plus" color={C.teal} /></View>
                    : v.kind === 'pack' ? <Stepper value={line.qty} onMinus={() => stepQty(line, -1)} onPlus={() => stepQty(line, 1)} onChange={(t) => setLine(v.id, { qty: latin(t) })} />
                    : <Badge tone="teal" text={num(line.qty) ? `${qty(line.qty)} কেজি` : 'যোগ হয়েছে'} />}
                </View>
                {line && v.kind === 'loose' ? (
                  <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}>
                    <Input style={{ flex: 1 }} label="কত কেজি" numeric value={line.byMoney ? (line.qty || '') : line.qty} onChangeText={(t) => setLine(v.id, { qty: latin(t), byMoney: false, amount: '' })} />
                    <Input style={{ flex: 1 }} label="অথবা কত টাকার" money value={line.byMoney ? line.amount : num(line.qty) ? line.total : ''} onChangeText={(t) => setLine(v.id, { amount: latin(t), byMoney: true, qty: '' })} />
                    <Pressable accessibilityLabel={`${line.name} বাদ দিন`} onPress={() => drop(v.id)} style={[sq, { backgroundColor: C.redSoft }]}><Icon name="trash-can-outline" color={C.red} /></Pressable>
                  </View>
                ) : null}
              </Card>
            );
          })}
        </>
      ) : null}

      {data && step === 3 ? (
        <>
          <T size={17} weight="700">ঠিক আছে কি না দেখুন</T>
          <Card>
            <Line label="কাস্টমার" value={bill.party?.name || 'নগদ কাস্টমার'} />
          </Card>
          {lines.map((l) => (
            <Card key={l.variant_id}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                <T weight="700" style={{ flex: 1 }}>{l.name}</T>
                <Pressable accessibilityLabel={`${l.name} বাদ দিন`} onPress={() => drop(l.variant_id)} hitSlop={10}><Icon name="trash-can-outline" color={C.red} /></Pressable>
              </View>
              <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}>
                <Input style={{ flex: 1 }} label={l.kind === 'pack' ? 'পরিমাণ' : 'কেজি'} numeric value={l.qty} onChangeText={(t) => setLine(l.variant_id, { qty: latin(t), byMoney: false, amount: '' })} />
                <Input style={{ flex: 1 }} label="দর (৳)" money editable={can('price_change')} value={l.price} onChangeText={(t) => setLine(l.variant_id, { price: latin(t), typed: true })} />
                <View style={{ flex: 1, alignItems: 'flex-end', paddingBottom: 10 }}><T size={17} weight="700">{money(l.total)}</T></View>
              </View>
              {num(l.qty) > l.stock ? <T size={13} color={C.red}>গুদামে আছে {qty(l.stock)} {unit(l.kind)}</T> : null}
            </Card>
          ))}
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Input style={{ flex: 1 }} label="ছাড় (৳)" money value={bill.discount} onChangeText={(t) => change({ discount: latin(t) })} />
            <Input style={{ flex: 1 }} label="ভাড়া/অন্যান্য (৳)" money value={bill.extra} onChangeText={(t) => change({ extra: latin(t) })} />
          </View>
          <Card>
            <Line label="পণ্যের মোট" value={money(subtotal)} />
            {num(bill.discount) ? <Line label="ছাড়" value={`−${money(num(bill.discount))}`} /> : null}
            {num(bill.extra) ? <Line label="ভাড়া/অন্যান্য" value={money(num(bill.extra))} /> : null}
            <Line label="দিতে হবে" value={money(total)} strong color={C.teal} />
          </Card>
          <Button kind="plain" icon="plus" title="আরও পণ্য যোগ করুন" onPress={() => setStep(2)} />
        </>
      ) : null}

      {data && step === 4 ? (
        <>
          <T size={17} weight="700">টাকা কত দিলেন?</T>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
            {accounts.map((a) => {
              const on = tendered.length === 1 && tendered[0].account_id === a.id;
              return (
                <Pressable key={a.id} accessibilityRole="button" onPress={() => change({ payments: [{ account_id: a.id, amount: total }] })} style={{ flexGrow: 1, flexBasis: '30%', alignItems: 'center', padding: 10, borderRadius: 12, borderWidth: 1.5, borderColor: on ? C.teal : C.border, backgroundColor: on ? C.tealSoft : '#fff', gap: 3 }}>
                  <Icon name={a.type === 'cash' ? 'cash' : a.type === 'bank' ? 'bank-outline' : 'cellphone'} size={24} color={on ? C.teal : C.muted} />
                  <T size={13} weight="600" numberOfLines={1}>{a.name}</T>
                </Pressable>
              );
            })}
          </View>
          {bill.party && can('credit_sale') ? <Button kind={!bill.payments.length ? 'soft' : 'plain'} title="পুরো বাকিতে" onPress={() => change({ payments: [] })} /> : null}
          <Card style={{ backgroundColor: C.navy, borderColor: C.navy, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
            <T color="#C9D4EA" weight="600">দিতে হবে</T>
            <T size={26} weight="700" color="#fff">{money(total)}</T>
          </Card>
          {(bill.payments.length ? bill.payments : tendered).map((p, i) => (
            <View key={i} style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}>
              <View style={{ flex: 1 }}>
                <Select label="মাধ্যম" value={p.account_id} options={accounts.map((a) => ({ value: a.id, label: a.name }))} onChange={(id) => change({ payments: tendered.map((x, j) => (j === i ? { ...x, account_id: id } : x)) })} />
              </View>
              <Input style={{ flex: 1.2 }} label="কাস্টমার দিলেন (৳)" money value={p.amount} onChangeText={(t) => change({ payments: tendered.map((x, j) => (j === i ? { ...x, amount: latin(t) } : x)) })} />
              {bill.payments.length ? <Pressable accessibilityLabel="বাদ দিন" onPress={() => change({ payments: bill.payments.filter((_, j) => j !== i) })} style={[sq, { marginBottom: 3 }]}><Icon name="close" color={C.muted} /></Pressable> : null}
            </View>
          ))}
          <Button small kind="soft" icon="plus" title={tendered.length ? 'আরেক মাধ্যমে কিছু দিলেন' : 'কত দিলেন লিখুন'} onPress={() => change({ payments: [...tendered, { account_id: accounts.find((a) => !tendered.some((p) => p.account_id === a.id))?.id || cash, amount: due || '' }] })} />
          <Card>
            <Line label="কাস্টমার দিলেন" value={money(given)} />
            {due ? <Line label="এই বিলে বাকি থাকবে" value={money(due)} strong color={C.red} /> : null}
            {due && bill.party ? <Line label="সেভ করলে মোট বাকি" value={money(round(bill.party.balance + due))} color={C.red} /> : null}
            {over && bill.party?.balance > 0 ? <Toggle label={`বাড়তি টাকা আগের বকেয়ায় জমা (${money(Math.min(over, bill.party.balance))})`} value={bill.toDue} onChange={(toDue) => change({ toDue })} /> : null}
            {giveBack ? <Line label="ফেরত দিন" value={money(giveBack)} strong color={C.green} /> : null}
          </Card>
          <DateField label="তারিখ" value={bill.date} max={today()} onChange={(d) => change({ date: d })} />
          <Input label="নোট (ঐচ্ছিক)" value={bill.note} maxLength={250} onChangeText={(note) => change({ note })} />
          {app.sms_enabled && bill.party ? <Toggle label="কাস্টমারকে SMS (নিয়ম অনুযায়ী)" value={bill.sms} onChange={(sms) => change({ sms })} /> : null}
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Button style={{ flex: 1 }} kind="plain" icon="pause" title="পরে করব (হোল্ড)" onPress={hold} />
            <Button kind="danger" title="বিল খালি" onPress={clear} />
          </View>
        </>
      ) : null}

      {done && focused ? (
        <Sheet title="বিক্রি সেভ হয়েছে" onClose={() => setDone(null)} footer={
          <>
            <Button icon="printer-outline" title="মেমো দেখুন / প্রিন্ট / পাঠান" kind="soft" onPress={() => { const id = done.id; setDone(null); navigation.navigate('Memo', { id }); }} />
            <Button title="পরের বিক্রি" onPress={() => setDone(null)} />
          </>
        }>
          <View style={{ alignItems: 'center' }}><Icon name="check-circle" size={60} color={C.green} /></View>
          <Card>
            <Line label="মেমো" value={String(done.id)} />
            <Line label="মোট" value={money(done.total)} strong />
            {done.due ? <Line label="বাকি" value={money(done.due)} color={C.red} /> : null}
            {done.change ? <Line label="ফেরত দিন" value={money(done.change)} strong color={C.green} /> : null}
          </Card>
        </Sheet>
      ) : null}
    </Screen>
  );
}
