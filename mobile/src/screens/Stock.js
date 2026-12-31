// Stock on hand, transfers between godowns, repacking, adjustments and the price list.
import { useRef, useState } from 'react';
import { Pressable, View } from 'react-native';
import { get, post } from '../api';
import { date, latin, money, num, qty, round, unit, uuid } from '../lib';
import { PagedList } from '../list';
import { can, confirmAction, isOwner, openForm, toast, useStore } from '../store';
import { C } from '../theme';
import { Badge, Button, Card, Chip, Empty, HeaderButton, Icon, Input, Line, Loading, Problem, Row, Screen, Segments, T, Toggle, useLoad } from '../ui';
import { Select } from '../form';

const stockData = async () => {
  const [variants, warehouses] = await Promise.all([get('variants', {}, { quiet: true }), get('warehouses', {}, { quiet: true })]);
  return { variants, warehouses };
};

export function Stock({ navigation }) {
  const [q, setQ] = useState('');
  const [place, setPlace] = useState(0);
  const { data, error, reload } = useLoad(stockData, []);
  const variants = data?.variants || [];
  const warehouses = data?.warehouses || [];
  const have = (v) => (place ? v.stock[place] || 0 : v.total_stock);
  const tons = (v) => (have(v) * (v.kind === 'loose' ? 1 : v.weight_kg)) / 1000;
  const shown = variants.filter((v) => `${v.product} ${v.brand || ''} ${v.label}`.toLowerCase().includes(q.trim().toLowerCase()));
  const value = shown.reduce((s, v) => s + (v.avg_cost === null ? 0 : v.avg_cost * have(v)), 0);

  async function opening() {
    const key = uuid();
    const done = await openForm({
      title: 'শুরুর স্টক যোগ করুন',
      note: 'খাতা থেকে বর্তমান মজুত তোলার জন্য। এটি লাভ-ক্ষতিতে ধরা হয় না।',
      fields: [
        { key: 'warehouse_id', label: 'গুদাম', type: 'select', options: warehouses.map((w) => ({ value: w.id, label: w.name })) },
        { key: 'variant_id', label: 'পণ্য', type: 'select', required: true, options: variants.map((v) => ({ value: v.id, label: `${v.product} · ${v.label}` })) },
        { key: 'qty', label: 'পরিমাণ (টি বা কেজি)', type: 'number', required: true },
        { key: 'cost_price', label: 'ক্রয় দর (প্রতি টি/কেজি, ৳)', type: 'money', required: true },
      ],
      model: { warehouse_id: warehouses[0]?.id },
      submit: (m) => post('stock-ops/adjust', { ...m, type: 'opening', qty: num(m.qty), cost_price: num(m.cost_price), uuid: key }),
    });
    if (done) reload();
  }

  const tools = [
    can('purchase') && ['নতুন কেনা', 'truck-plus-outline', () => navigation.navigate('Purchase')],
    (can('stock') || can('reports')) && ['স্থানান্তর', 'swap-horizontal', () => navigation.navigate('Transfers')],
    can('stock') && ['বস্তা ভাঙা', 'call-split', () => navigation.navigate('StockOps', { kind: 'repack' })],
    can('stock') && ['সমন্বয়', 'tune-variant', () => navigation.navigate('StockOps', { kind: 'adjust' })],
    isOwner() && ['পণ্য ও দাম', 'tag-outline', () => navigation.navigate('Products')],
    isOwner() && ['শুরুর স্টক', 'package-variant-plus', opening],
  ].filter(Boolean);

  return (
    <Screen title="স্টক" navigation={navigation} refresh={reload}>
      {tools.length ? (
        <Card style={{ flexDirection: 'row', flexWrap: 'wrap', paddingHorizontal: 4, gap: 0, rowGap: 12 }}>
          {tools.map(([label, icon, run]) => (
            <Pressable key={label} onPress={run} style={{ width: '33.33%', alignItems: 'center', gap: 4 }}>
              <Chip icon={icon} />
              <T size={12.5} weight="600">{label}</T>
            </Pressable>
          ))}
        </Card>
      ) : null}
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : (
        <>
          <Input placeholder="পণ্য খুঁজুন" value={q} onChangeText={setQ} />
          {warehouses.length > 1 ? <Segments value={place} onChange={setPlace} options={[{ value: 0, label: 'সব গুদাম' }, ...warehouses.map((w) => ({ value: w.id, label: w.name }))]} /> : null}
          <Card style={{ backgroundColor: C.navy, borderColor: C.navy, flexDirection: 'row', justifyContent: 'space-between' }}>
            <View><T size={12.5} color="#C9D4EA">মোট স্টক</T><T size={22} weight="700" color="#fff">{qty(round(shown.reduce((s, v) => s + tons(v), 0), 3))} টন</T></View>
            {value ? <View style={{ alignItems: 'flex-end' }}><T size={12.5} color="#C9D4EA">ক্রয়মূল্য</T><T size={22} weight="700" color="#fff">{money(round(value))}</T></View> : null}
          </Card>
          {!shown.length ? <Empty text="কোনো পণ্য নেই" /> : shown.map((v) => {
            const low = v.low_stock > 0 && v.total_stock <= v.low_stock;
            return (
              <Row key={v.id} icon={v.kind === 'loose' ? 'scale' : 'sack'} tone={low ? 'red' : v.kind === 'loose' ? 'amber' : 'teal'}
                title={`${v.product} · ${v.label}`}
                sub={!place && warehouses.length > 1 ? warehouses.map((w) => `${w.name} ${qty(v.stock[w.id] || 0)}`).join(' · ') : `${money(v.sale_price)}${v.kind === 'loose' ? '/কেজি' : ''}`}
                value={`${qty(have(v))} ${unit(v.kind)}`} valueColor={low || have(v) <= 0 ? C.red : C.ink}
                note={low ? 'কম স্টক' : undefined} noteTone="red" />
            );
          })}
        </>
      )}
    </Screen>
  );
}

const STATUS = { sent: ['পথে', 'amber'], received: ['গৃহীত', 'green'], cancelled: ['বাতিল', 'gray'] };

export function Transfers({ navigation }) {
  const list = useRef(null);
  async function receive(row) {
    const done = await openForm({
      title: `${row.from} থেকে গ্রহণ`,
      note: 'যা হাতে পেলেন সেই পরিমাণ লিখুন। কম হলে কারণ দিন।',
      fields: [...row.items.map((i) => ({ key: `q${i.id}`, label: `${i.name} (পাঠানো ${qty(i.qty)})`, type: 'number', required: true })), { key: 'note', label: 'কম পেলে কারণ' }],
      model: Object.fromEntries(row.items.map((i) => [`q${i.id}`, String(i.qty)])),
      ok: 'গ্রহণ করুন',
      submit: (m) => post(`transfers/${row.id}/receive`, { note: m.note, items: row.items.map((i) => ({ id: i.id, qty: num(m[`q${i.id}`]) })) }),
    });
    if (done) list.current?.reload();
  }
  async function cancel(row) {
    if (await confirmAction('স্থানান্তর বাতিল করবেন?', 'মাল আগের গুদামের স্টকে ফিরে যাবে।')) {
      await post(`transfers/${row.id}/cancel`);
      list.current?.reload();
    }
  }
  return (
    <Screen title="গুদাম স্থানান্তর" navigation={navigation} scroll={false}
      footer={can('stock') ? <Button icon="plus" title="নতুন স্থানান্তর" onPress={() => navigation.navigate('TransferNew')} /> : null}>
      <PagedList ref={list} path="transfers" empty="কোনো স্থানান্তর নেই" render={(r) => (
        <Row icon="swap-horizontal" tone="blue" title={`${r.from} → ${r.to}`} sub={`${date(r.date)}${r.note ? ` · ${r.note}` : ''}`} note={STATUS[r.status][0]} noteTone={STATUS[r.status][1]}>
          {r.items.map((i) => <Line key={i.id} label={`${i.name}${i.received_qty !== null && i.received_qty < i.qty ? ` (পেয়েছে ${qty(i.received_qty)})` : ''}`} value={qty(i.qty)} />)}
          {r.can_receive || (r.can_cancel && can('stock')) ? (
            <View style={{ flexDirection: 'row', gap: 8 }}>
              {r.can_receive ? <Button style={{ flex: 1 }} small title="গ্রহণ করুন" onPress={() => receive(r)} /> : null}
              {r.can_cancel && can('stock') ? <Button small kind="danger" title="বাতিল" onPress={() => cancel(r)} /> : null}
            </View>
          ) : null}
        </Row>
      )} />
    </Screen>
  );
}

export function TransferNew({ navigation }) {
  const { user } = useStore();
  const [form, setForm] = useState({ from: 0, to: 0, note: '', items: {} });
  const [saving, setSaving] = useState(false);
  const [key] = useState(uuid);
  const { data, error, reload } = useLoad(async () => {
    const [variants, warehouses] = await Promise.all([get('variants', {}, { quiet: true }), get('warehouses', { all: 1 }, { quiet: true })]);
    return { variants, warehouses: warehouses.filter((w) => w.active) };
  }, []);
  const mine = (data?.warehouses || []).filter((w) => user.warehouse_ids.includes(w.id));
  const from = form.from || mine[0]?.id;
  const to = form.to || data?.warehouses.find((w) => w.id !== from)?.id;
  const stocked = (data?.variants || []).filter((v) => (v.stock[from] || 0) > 0);

  async function send() {
    const items = stocked.filter((v) => num(form.items[v.id]) > 0).map((v) => ({ variant_id: v.id, qty: num(form.items[v.id]) }));
    if (!to) return toast('কোথায় পাঠাবেন বাছুন', true);
    if (!items.length) return toast('অন্তত একটি পণ্যের পরিমাণ দিন', true);
    setSaving(true);
    try {
      await post('transfers', { uuid: key, from_warehouse_id: from, to_warehouse_id: to, note: form.note, items });
      toast('পাঠানো হয়েছে');
      navigation.goBack();
    } catch (e) {
      if (!e.handled) throw e;
    } finally {
      setSaving(false);
    }
  }

  return (
    <Screen title="নতুন স্থানান্তর" navigation={navigation} footer={data ? <Button icon="send" title="পাঠান" busy={saving} onPress={send} /> : null}>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : (
        <>
          <Card style={{ gap: 10 }}>
            <Select label="কোথা থেকে" value={from} onChange={(id) => setForm({ ...form, from: id, items: {} })} options={mine.map((w) => ({ value: w.id, label: w.name }))} />
            <Select label="কোথায়" value={to} onChange={(id) => setForm({ ...form, to: id })} options={data.warehouses.filter((w) => w.id !== from).map((w) => ({ value: w.id, label: w.name }))} />
          </Card>
          <T weight="700">যা পাঠাবেন, তার পাশে পরিমাণ লিখুন</T>
          {!stocked.length ? <Empty text="এই গুদামে কোনো মাল নেই" /> : stocked.map((v) => (
            <Card key={v.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 8 }}>
              <View style={{ flex: 1 }}>
                <T weight="600">{v.product} · {v.label}</T>
                <T size={12.5} color={C.muted}>আছে {qty(v.stock[from])} {unit(v.kind)}</T>
              </View>
              <Input style={{ width: 96 }} numeric accessibilityLabel={`${v.product} ${v.label} পরিমাণ`} placeholder="0" value={form.items[v.id]} onChangeText={(t) => setForm({ ...form, items: { ...form.items, [v.id]: latin(t) } })} />
            </Card>
          ))}
          <Input label="নোট (গাড়ি, চালক)" value={form.note} onChangeText={(note) => setForm({ ...form, note })} />
        </>
      )}
    </Screen>
  );
}

const TYPES = { repack: 'ভাঙা/প্যাকিং', adjust: 'সমন্বয়', opening: 'শুরুর স্টক' };

export function StockOps({ navigation, route }) {
  const repack = route.params?.kind === 'repack';
  const list = useRef(null);

  async function create() {
    const { variants, warehouses: all } = await stockData();
    const warehouses = all.filter((w) => w.active);
    const key = uuid();
    const find = (id) => variants.find((v) => v.id === id);
    const options = (m) => variants.map((v) => ({ value: v.id, label: `${v.product} · ${v.label}`, sub: `আছে ${qty(v.stock[m.warehouse_id] || 0)} ${unit(v.kind)}` }));
    const weight = (id, n) => (find(id) ? `${qty(round((find(id).kind === 'loose' ? 1 : find(id).weight_kg) * num(n), 3))} কেজি` : '');
    const warehouse = { key: 'warehouse_id', label: 'গুদাম', type: 'select', options: warehouses.map((w) => ({ value: w.id, label: w.name })) };
    const done = await openForm({
      title: repack ? 'বস্তা ভাঙা বা প্যাকেট করা' : 'স্টক সমন্বয়',
      note: repack ? 'যেমন: 1টি 50 কেজি বস্তা ভেঙে 50 কেজি খোলা সার, বা খোলা থেকে 5 কেজির প্যাকেট।' : 'গুনে যা কম পেলেন বিয়োগ চিহ্ন দিয়ে লিখুন (যেমন -2), বেশি পেলে শুধু সংখ্যা।',
      fields: repack
        ? [
            warehouse,
            { key: 'from_variant_id', label: 'যা ভাঙবেন', type: 'select', required: true, options },
            { key: 'from_qty', label: 'কতটি / কত কেজি', type: 'number', required: true, hint: (m) => weight(m.from_variant_id, m.from_qty) },
            { key: 'to_variant_id', label: 'যা তৈরি হবে', type: 'select', required: true, options: (m) => options(m).filter((o) => find(o.value).product_id === find(m.from_variant_id)?.product_id && o.value !== m.from_variant_id) },
            { key: 'to_qty', label: 'কতটি / কত কেজি', type: 'number', required: true, hint: (m) => weight(m.to_variant_id, m.to_qty) },
            { key: 'note', label: 'নোট' },
          ]
        : [
            warehouse,
            { key: 'variant_id', label: 'পণ্য', type: 'select', required: true, options },
            { key: 'qty', label: 'কম (−) বা বেশি (+)', type: 'number', signed: true, required: true },
            { key: 'note', label: 'কারণ', required: true },
          ],
      model: { warehouse_id: warehouses[0]?.id },
      submit: (m) => post(`stock-ops/${repack ? 'repack' : 'adjust'}`, repack
        ? { ...m, from_qty: num(m.from_qty), to_qty: num(m.to_qty), uuid: key }
        : { ...m, type: 'adjust', qty: num(m.qty), uuid: key }),
    });
    if (done) list.current?.reload();
  }

  return (
    <Screen title={repack ? 'বস্তা ভাঙা ও প্যাকিং' : 'স্টক সমন্বয়'} navigation={navigation} scroll={false}
      footer={<Button icon="plus" title={repack ? 'ভাঙুন / প্যাক করুন' : 'নতুন সমন্বয়'} onPress={create} />}>
      <PagedList ref={list} path="stock-ops" empty="এখনো কিছু নেই" render={(r) => (
        <Row icon={r.type === 'repack' ? 'call-split' : 'tune-variant'} tone="amber" title={r.summary} sub={`${date(r.date)} · ${r.warehouse} · ${r.staff}${r.note ? ` · ${r.note}` : ''}`} note={TYPES[r.type]} noteTone="amber" />
      )} />
    </Screen>
  );
}

export function Products({ navigation }) {
  const [q, setQ] = useState('');
  const { data, error, reload } = useLoad(() => get('variants', { all: 1 }, { quiet: true }), []);
  const products = new Map();
  for (const v of data || []) {
    if (!`${v.product} ${v.brand || ''}`.toLowerCase().includes(q.trim().toLowerCase())) continue;
    if (!products.has(v.product_id)) products.set(v.product_id, { id: v.product_id, name: v.product, brand: v.brand, sizes: [] });
    products.get(v.product_id).sizes.push(v);
  }
  return (
    <Screen title="পণ্য ও দাম" navigation={navigation} refresh={reload} footer={<Button icon="plus" title="নতুন পণ্য" onPress={() => navigation.navigate('ProductEdit', {})} />}>
      <Input placeholder="পণ্য খুঁজুন" value={q} onChangeText={setQ} />
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : !products.size ? <Empty text="কোনো পণ্য নেই। “নতুন পণ্য” চেপে ইউরিয়া, টিএসপি ইত্যাদি যোগ করুন।" /> : [...products.values()].map((p) => (
        <Card key={p.id} onPress={() => navigation.navigate('ProductEdit', { product: p })}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <T size={17} weight="700" style={{ flex: 1 }}>{p.name} <T color={C.muted}>{p.brand}</T></T>
            <Icon name="pencil-outline" color={C.teal} />
          </View>
          {p.sizes.map((v) => (
            <View key={v.id} style={{ borderTopWidth: 1, borderColor: C.line2, paddingTop: 6, opacity: v.active ? 1 : 0.5 }}>
              <Line label={`${v.label} · স্টক ${qty(v.total_stock)}`} value={money(v.sale_price)} />
              <T size={12} color={C.muted}>{[v.wholesale_price > 0 ? `পাইকারি ${money(v.wholesale_price)}` : '', v.avg_cost ? `গড় ক্রয় ${money(v.avg_cost)}` : '', v.active ? '' : 'বন্ধ'].filter(Boolean).join(' · ')}</T>
            </View>
          ))}
        </Card>
      ))}
    </Screen>
  );
}

const size = (kind, weight) => ({ key: uuid(), label: kind === 'loose' ? 'খোলা' : `${weight} কেজি`, kind, weight_kg: String(weight), sale_price: '', wholesale_price: '', low_stock: '', active: true });

export function ProductEdit({ navigation, route }) {
  const p = route.params?.product;
  const text = (v) => (v ? String(v) : '');
  const [form, setForm] = useState(() => p
    ? { name: p.name, brand: p.brand || '', active: p.sizes.some((v) => v.product_active), variants: p.sizes.map((v) => ({ key: String(v.id), id: v.id, label: v.label, kind: v.kind, weight_kg: String(v.weight_kg), sale_price: String(v.sale_price), wholesale_price: text(v.wholesale_price), low_stock: text(v.low_stock), active: !!v.size_active })) }
    : { name: '', brand: '', active: true, variants: [size('pack', 50), size('loose', 1)] });
  const [saving, setSaving] = useState(false);
  const setSize = (key, patch) => setForm((f) => ({ ...f, variants: f.variants.map((v) => (v.key === key ? { ...v, ...patch } : v)) }));

  async function save() {
    if (!form.name.trim()) return toast('পণ্যের নাম দিন', true);
    if (form.variants.some((v) => v.sale_price === '')) return toast('প্রতিটি সাইজের খুচরা দাম দিন', true);
    setSaving(true);
    try {
      await post(p ? `products/${p.id}` : 'products', {
        ...form,
        variants: form.variants.map(({ key, ...v }) => ({ ...v, weight_kg: num(v.weight_kg), sale_price: num(v.sale_price), wholesale_price: num(v.wholesale_price), low_stock: num(v.low_stock) })),
      });
      toast('সেভ হয়েছে');
      navigation.goBack();
    } catch (e) {
      if (!e.handled) throw e;
    } finally {
      setSaving(false);
    }
  }

  return (
    <Screen title={p ? 'পণ্য সম্পাদনা' : 'নতুন পণ্য'} navigation={navigation} footer={<Button icon="check" title="সেভ করুন" busy={saving} onPress={save} />}>
      <Card style={{ gap: 10 }}>
        <Input label="পণ্যের নাম *" value={form.name} onChangeText={(name) => setForm({ ...form, name })} />
        <Input label="ব্র্যান্ড/কোম্পানি" value={form.brand} onChangeText={(brand) => setForm({ ...form, brand })} />
        <Toggle label="পণ্য চালু" value={form.active} onChange={(active) => setForm({ ...form, active })} />
      </Card>
      {form.variants.map((v) => (
        <Card key={v.key} style={{ gap: 8 }}>
          {v.id ? <Badge tone="teal" text={v.kind === 'loose' ? 'খোলা (কেজি)' : 'বস্তা/প্যাকেট'} /> : (
            <Segments value={v.kind} onChange={(kind) => setSize(v.key, { kind, label: kind === 'loose' ? 'খোলা' : `${v.weight_kg} কেজি` })} options={[{ value: 'pack', label: 'বস্তা/প্যাকেট' }, { value: 'loose', label: 'খোলা (কেজি)' }]} />
          )}
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Input style={{ flex: 1 }} label="সাইজের নাম" value={v.label} onChangeText={(label) => setSize(v.key, { label })} />
            {v.kind === 'pack' ? <Input style={{ flex: 1 }} label="ওজন (কেজি)" numeric editable={!v.id} value={v.weight_kg} onChangeText={(t) => setSize(v.key, { weight_kg: latin(t) })} /> : null}
          </View>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Input style={{ flex: 1 }} label="খুচরা দাম *" money value={v.sale_price} onChangeText={(t) => setSize(v.key, { sale_price: latin(t) })} />
            <Input style={{ flex: 1 }} label="পাইকারি দাম" money value={v.wholesale_price} onChangeText={(t) => setSize(v.key, { wholesale_price: latin(t) })} />
          </View>
          <Input label={`কম স্টক সীমা (${unit(v.kind)})`} numeric value={v.low_stock} onChangeText={(t) => setSize(v.key, { low_stock: latin(t) })} />
          <Toggle label="এই সাইজ চালু" value={v.active} onChange={(active) => setSize(v.key, { active })} />
          {!v.id && form.variants.length > 1 ? <Button small kind="danger" title="এই সাইজ বাদ" onPress={() => setForm({ ...form, variants: form.variants.filter((x) => x.key !== v.key) })} /> : null}
        </Card>
      ))}
      <Button kind="soft" icon="plus" title="আরেকটি সাইজ" onPress={() => setForm({ ...form, variants: [...form.variants, size('pack', 5)] })} />
    </Screen>
  );
}
