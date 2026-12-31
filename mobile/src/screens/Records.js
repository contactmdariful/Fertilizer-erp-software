// Lists of past sales and purchases, held bills and returns.
import { useRef, useState } from 'react';
import { Image, View } from 'react-native';
import { authHeaders, del, get, post, url } from '../api';
import { disk } from '../device';
import { date, money, num, qty, unit, uuid } from '../lib';
import { PagedList } from '../list';
import { can, confirmAction, openForm, set, state } from '../store';
import { C } from '../theme';
import { Badge, Button, Card, Empty, HeaderButton, Input, Line, Loading, Problem, Row, Screen, T, useLoad } from '../ui';
import { DateField } from '../form';

function Filters({ filter, setFilter, placeholder }) {
  return (
    <View style={{ gap: 8 }}>
      <Input placeholder={placeholder} value={filter.q} onChangeText={(q) => setFilter({ ...filter, q })} />
      <View style={{ flexDirection: 'row', gap: 8 }}>
        <View style={{ flex: 1 }}><DateField placeholder="কবে থেকে" clearable value={filter.from} onChange={(from) => setFilter({ ...filter, from })} /></View>
        <View style={{ flex: 1 }}><DateField placeholder="কবে পর্যন্ত" clearable value={filter.to} onChange={(to) => setFilter({ ...filter, to })} /></View>
      </View>
    </View>
  );
}

export function Sales({ navigation }) {
  const [filter, setFilter] = useState({ q: '', from: '', to: '' });
  return (
    <Screen title="বিক্রির তালিকা" navigation={navigation} scroll={false}
      actions={<HeaderButton label="বিক্রি ফেরত" icon="keyboard-return" onPress={() => navigation.navigate('SaleReturns')} />}>
      <PagedList path="sales" params={filter} empty="কোনো বিক্রি নেই"
        header={<Filters filter={filter} setFilter={setFilter} placeholder="মেমো নম্বর, নাম বা মোবাইল" />}
        render={(r) => (
          <Row icon="receipt-text-outline" off={r.status === 'void'} title={r.customer} sub={`মেমো ${r.id} · ${date(r.date)} · ${r.staff}`}
            value={money(r.total)} note={r.status === 'void' ? 'বাতিল' : r.due > 0 ? `বাকি ${money(r.due)}` : 'পরিশোধ'} noteTone={r.status === 'void' ? 'gray' : r.due > 0 ? 'red' : 'green'}
            onPress={() => navigation.navigate('Memo', { id: r.id })} />
        )} />
    </Screen>
  );
}

export function SaleReturns({ navigation }) {
  return (
    <Screen title="বিক্রি ফেরত" sub="ফেরত নিতে মেমো খুলে “ফেরত নিন” চাপুন" navigation={navigation} scroll={false}>
      <PagedList path="sale-returns" empty="কোনো ফেরত নেই" render={(r) => (
        <Row icon="keyboard-return" tone="amber" title={r.customer || 'নগদ কাস্টমার'} sub={`মেমো ${r.sale_id} · ${date(r.date)} · ${r.staff}`}
          value={money(r.total)} note={r.refund ? `টাকা ফেরত ${money(r.refund)}` : undefined} noteTone="amber"
          onPress={() => navigation.navigate('Memo', { id: r.sale_id })} />
      )} />
    </Screen>
  );
}

export function Held({ navigation }) {
  const { data, error, reload } = useLoad(() => get('held', {}, { quiet: true }), []);

  async function resume(row) {
    const key = `cart-${state.user.id}`;
    if (disk.read(key)?.items?.length && !(await confirmAction('চলতি বিল বদলাবেন?', 'বিক্রি পাতায় একটি অসম্পূর্ণ বিল আছে। এই হোল্ড বিল আনলে সেটি মুছে যাবে।', 'আনুন'))) return;
    set({ warehouse: row.warehouse_id });
    const items = (row.data.items || []).map((i) => ({ ...i, typed: i.typed ?? (i.list !== undefined && Number(i.price) !== Number(i.list)) }));
    disk.write(key, { ...row.data, items, uuid: uuid(), held_id: row.id });
    navigation.popTo('Tabs', { screen: 'Sell' });
  }
  const remove = async (row) => {
    if (await confirmAction('হোল্ড বিল মুছবেন?', row.label)) {
      await del(`held/${row.id}`);
      reload();
    }
  };

  return (
    <Screen title="হোল্ড করা বিল" navigation={navigation} refresh={reload}>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : !data.length ? <Empty text="কোনো হোল্ড করা বিল নেই" /> : data.map((r) => (
        <Row key={r.id} icon="pause" tone="amber" title={r.label} sub={String(r.at || '')}>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Button style={{ flex: 1 }} small title="আবার খুলুন" onPress={() => resume(r)} />
            <Button small kind="danger" title="মুছুন" onPress={() => remove(r)} />
          </View>
        </Row>
      ))}
    </Screen>
  );
}

export function Purchases({ navigation }) {
  const [filter, setFilter] = useState({ q: '', from: '', to: '' });
  return (
    <Screen title="কেনার তালিকা" navigation={navigation} scroll={false}
      actions={<>
        <HeaderButton label="কেনা ফেরত" icon="keyboard-return" onPress={() => navigation.navigate('PurchaseReturns')} />
        {can('purchase') ? <HeaderButton label="নতুন কেনা" icon="plus" onPress={() => navigation.navigate('Purchase')} /> : null}
      </>}>
      <PagedList path="purchases" params={filter} empty="কোনো কেনা নেই"
        header={<Filters filter={filter} setFilter={setFilter} placeholder="সাপ্লায়ার বা চালান নম্বর" />}
        render={(r) => (
          <Row icon="truck-outline" tone="blue" off={r.status === 'void'} title={r.supplier} sub={`চালান ${r.invoice_no || r.id} · ${date(r.date)}`}
            value={money(r.total)} note={r.status === 'void' ? 'বাতিল' : `দেওয়া ${money(r.paid)}`} noteTone={r.status === 'void' ? 'gray' : 'blue'}
            onPress={() => navigation.navigate('PurchaseView', { id: r.id })} />
        )} />
    </Screen>
  );
}

export function PurchaseView({ navigation, route }) {
  const { id } = route.params;
  const { data: p, error, reload } = useLoad(() => get(`purchases/${id}`, {}, { quiet: true }), [id]);
  const [photo, setPhoto] = useState(false);
  const busy = useRef(false);

  async function cancel() {
    const done = await openForm({
      title: `চালান ${p.invoice_no || p.id} বাতিল`,
      fields: [{ key: 'reason', label: 'কারণ', type: 'textarea', required: true }],
      ok: 'বাতিল করুন', danger: true,
      submit: (m) => post(`purchases/${p.id}/void`, m),
    });
    if (done) reload();
  }
  async function giveBack() {
    if (busy.current) return;
    busy.current = true;
    const accounts = (await get('accounts').finally(() => (busy.current = false))).filter((a) => a.active);
    const items = p.items.filter((i) => i.returnable > 0);
    const key = uuid();
    const done = await openForm({
      title: 'সাপ্লায়ারকে ফেরত',
      note: 'ফেরত পণ্যের দাম দেনা থেকে কমবে।',
      fields: [
        ...items.map((i) => ({ key: `q${i.id}`, label: `${i.name} (সর্বোচ্চ ${qty(i.returnable)} ${unit(i.kind)})`, type: 'number' })),
        { key: 'refund', label: 'টাকা ফেরত পেলে (৳)', type: 'money' },
        { key: 'refund_account_id', label: 'কোন অ্যাকাউন্টে', type: 'select', options: accounts.map((a) => ({ value: a.id, label: a.name })) },
        { key: 'note', label: 'নোট' },
      ],
      model: { refund_account_id: accounts[0]?.id },
      ok: 'ফেরত দিন',
      submit: (m) => post(`purchases/${p.id}/return`, {
        uuid: key, refund: num(m.refund), refund_account_id: m.refund_account_id, note: m.note,
        items: items.map((i) => ({ id: i.id, qty: num(m[`q${i.id}`]) })),
      }),
    });
    if (done) reload();
  }

  return (
    <Screen title={p ? `চালান ${p.invoice_no || p.id}` : 'চালান'} sub={p ? `${p.supplier} · ${date(p.date)}` : ''} navigation={navigation} refresh={reload}>
      {error ? <Problem error={error} retry={reload} /> : !p ? <Loading /> : (
        <>
          {p.status === 'void' ? <Card style={{ backgroundColor: C.redSoft }}><T color={C.red} weight="600">বাতিল: {p.void_reason}</T></Card> : null}
          <Card>
            {p.items.map((i) => <Line key={i.id} label={`${i.name}\n${qty(i.qty)} ${unit(i.kind)} × ${money(i.price)}`} value={money(i.total)} />)}
          </Card>
          <Card>
            {p.discount ? <Line label="ছাড়" value={`−${money(p.discount)}`} /> : null}
            <Line label="বিল" value={money(p.total)} strong />
            <Line label="সাথে পরিশোধ" value={money(p.paid)} color={C.green} />
            {p.transport || p.labour ? <Line label="পরিবহন + লেবার" value={money(p.transport + p.labour)} /> : null}
            {p.note ? <T size={12.5} color={C.muted}>নোট: {p.note}</T> : null}
          </Card>
          {p.attachment ? (
            photo ? <Image source={{ uri: url('file', { path: p.attachment }), headers: authHeaders() }} style={{ height: 420, borderRadius: 12 }} resizeMode="contain" />
              : <Button kind="plain" icon="image-outline" title="চালানের ছবি দেখুন" onPress={() => setPhoto(true)} />
          ) : null}
          {p.status === 'active' && can('return') && p.items.some((i) => i.returnable > 0) ? <Button kind="plain" icon="keyboard-return" title="সাপ্লায়ারকে ফেরত দিন" onPress={giveBack} /> : null}
          {p.status === 'active' && can('void') ? <Button kind="danger" icon="cancel" title="চালান বাতিল করুন" onPress={cancel} /> : null}
        </>
      )}
    </Screen>
  );
}

export function PurchaseReturns({ navigation }) {
  return (
    <Screen title="কেনা ফেরত" sub="ফেরত দিতে কেনার তালিকা থেকে চালান খুলুন" navigation={navigation} scroll={false}>
      <PagedList path="purchase-returns" empty="কোনো ফেরত নেই" render={(r) => (
        <Row icon="keyboard-return" tone="amber" title={r.supplier} sub={`চালান ${r.purchase_id} · ${date(r.date)}`} value={money(r.total)}
          note={r.refund ? `টাকা ফেরত ${money(r.refund)}` : undefined} noteTone="amber" onPress={() => navigation.navigate('PurchaseView', { id: r.purchase_id })} />
      )} />
    </Screen>
  );
}
