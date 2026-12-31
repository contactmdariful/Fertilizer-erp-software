// New purchase: supplier → goods → extra costs → payment, on one scrolling page with numbered blocks.
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { formData, get, post } from '../api';
import { latin, money, num, qty, round, today, unit, uuid } from '../lib';
import { can, isOwner, set, toast, useStore } from '../store';
import { C } from '../theme';
import { Button, Card, Icon, Input, Line, Loading, Problem, Screen, T, useLoad } from '../ui';
import { DateField, PartyPicker, PhotoField, Select } from '../form';

const blank = () => ({ key: uuid(), variant_id: '', qty: '', price: '', sale_price: '' });
const fresh = () => ({ uuid: uuid(), party: null, invoice_no: '', date: today(), items: [blank()], transport: '', labour: '', discount: '', paid: '', account_id: '', expense_account_id: '', note: '', photo: null });

const Step = ({ n, title, sub }) => (
  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 4 }}>
    <View style={{ width: 28, height: 28, borderRadius: 14, backgroundColor: C.teal, alignItems: 'center', justifyContent: 'center' }}><T weight="700" color="#fff">{n}</T></View>
    <View style={{ flex: 1 }}>
      <T size={16} weight="700">{title}</T>
      {sub ? <T size={12} color={C.muted}>{sub}</T> : null}
    </View>
  </View>
);

export default function Purchase({ navigation }) {
  const { user, warehouse } = useStore();
  const [bill, setBill] = useState(fresh);
  const [saving, setSaving] = useState(false);
  const { data, error, reload } = useLoad(async () => {
    const [variants, accounts, warehouses] = await Promise.all([get('variants', {}, { quiet: true }), get('accounts', {}, { quiet: true }), get('warehouses', {}, { quiet: true })]);
    return { variants, accounts: accounts.filter((a) => a.active), warehouses: warehouses.filter((w) => w.active && user.warehouse_ids.includes(w.id)) };
  }, []);
  const change = (patch) => setBill((b) => ({ ...b, ...patch }));
  const setLine = (key, patch) => setBill((b) => ({ ...b, items: b.items.map((l) => (l.key === key ? { ...l, ...patch } : l)) }));

  const variants = data?.variants || [];
  const accounts = data?.accounts || [];
  const warehouses = data?.warehouses || [];
  const place = warehouses.some((w) => w.id === warehouse) ? warehouse : warehouses[0]?.id;
  const account = bill.account_id || accounts[0]?.id;
  const carryAccount = bill.expense_account_id || accounts[0]?.id;
  const kind = (id) => variants.find((v) => v.id === id)?.kind;
  const lineTotal = (l) => round(num(l.qty) * num(l.price));
  const subtotal = round(bill.items.reduce((s, l) => s + lineTotal(l), 0));
  const total = round(subtotal - num(bill.discount));
  const carry = round(num(bill.transport) + num(bill.labour));
  const due = round(total - num(bill.paid));

  const choose = (key, id) => {
    const v = variants.find((x) => x.id === id);
    setLine(key, { variant_id: id, price: v.avg_cost || '', sale_price: v.sale_price || '' });
  };

  async function save() {
    if (!bill.party) return toast('সাপ্লায়ার বাছুন', true);
    const items = bill.items.filter((l) => l.variant_id && num(l.qty) > 0).map((l) => ({ variant_id: l.variant_id, qty: num(l.qty), price: num(l.price), sale_price: l.sale_price === '' ? '' : num(l.sale_price) }));
    if (!items.length) return toast('অন্তত একটি পণ্য ও পরিমাণ দিন', true);
    setSaving(true);
    try {
      const res = await post('purchases', formData({
        uuid: bill.uuid, party_id: bill.party.id, warehouse_id: place, date: bill.date, invoice_no: bill.invoice_no, items,
        transport: num(bill.transport), labour: num(bill.labour), discount: num(bill.discount), paid: num(bill.paid),
        account_id: account, expense_account_id: carryAccount, note: bill.note, attachment: bill.photo?.file,
      }));
      toast(`কেনা সেভ হয়েছে (চালান ${bill.invoice_no || res.id})`);
      setBill(fresh());
      navigation.replace('PurchaseView', { id: res.id });
    } catch (e) {
      if (e.status && e.status < 500) change({ uuid: uuid() });
      if (!e.handled) throw e;
    } finally {
      setSaving(false);
    }
  }

  return (
    <Screen title="নতুন কেনা" sub="উপর থেকে নিচে ক্রমে পূরণ করুন" navigation={navigation}
      footer={data ? <Button icon="check" title={`কেনা সেভ করুন · ${money(total)}`} busy={saving} onPress={save} /> : null}>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : (
        <>
          <Step n="1" title="কার কাছ থেকে, কোন গুদামে" />
          <Card style={{ gap: 10 }}>
            <PartyPicker type="supplier" label="সাপ্লায়ার *" value={bill.party} onChange={(party) => change({ party })} />
            <Select label="গুদাম" value={place} onChange={(id) => set({ warehouse: id })} options={warehouses.map((w) => ({ value: w.id, label: w.name }))} />
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <View style={{ flex: 1 }}><DateField label="তারিখ" value={bill.date} max={today()} onChange={(d) => change({ date: d })} /></View>
              <Input style={{ flex: 1 }} label="চালান নম্বর" value={bill.invoice_no} maxLength={60} onChangeText={(invoice_no) => change({ invoice_no })} />
            </View>
          </Card>

          <Step n="2" title="কী কিনলেন" sub="পণ্য বাছুন, পরিমাণ ও ক্রয়দর লিখুন" />
          {bill.items.map((l) => (
            <Card key={l.key} style={{ gap: 8 }}>
              <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}>
                <View style={{ flex: 1 }}>
                  <Select label="পণ্য" value={l.variant_id} placeholder="পণ্য বাছুন" onChange={(id) => choose(l.key, id)}
                    options={variants.map((v) => ({ value: v.id, label: `${v.product} · ${v.label}`, sub: `স্টক ${qty(v.total_stock)} ${unit(v.kind)}` }))} />
                </View>
                {bill.items.length > 1 ? (
                  <Pressable accessibilityLabel="বাদ দিন" onPress={() => change({ items: bill.items.filter((x) => x.key !== l.key) })} style={{ width: 44, height: 46, borderRadius: 11, backgroundColor: C.redSoft, alignItems: 'center', justifyContent: 'center' }}>
                    <Icon name="trash-can-outline" color={C.red} />
                  </Pressable>
                ) : null}
              </View>
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <Input style={{ flex: 1 }} label={`পরিমাণ (${unit(kind(l.variant_id))})`} numeric value={l.qty} placeholder={kind(l.variant_id) === 'loose' ? 'কেজি' : 'কয় বস্তা'} onChangeText={(t) => setLine(l.key, { qty: latin(t) })} />
                <Input style={{ flex: 1 }} label="ক্রয়দর (৳)" money value={l.price} onChangeText={(t) => setLine(l.key, { price: latin(t) })} />
              </View>
              <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}>
                {isOwner() ? <Input style={{ flex: 1 }} label="বিক্রির দর (৳)" money value={l.sale_price} onChangeText={(t) => setLine(l.key, { sale_price: latin(t) })} /> : <View style={{ flex: 1 }} />}
                <View style={{ flex: 1, alignItems: 'flex-end', paddingBottom: 10 }}><T size={17} weight="700">{money(lineTotal(l))}</T></View>
              </View>
            </Card>
          ))}
          <Button kind="soft" icon="plus" title="আরেকটি পণ্য" onPress={() => change({ items: [...bill.items, blank()] })} />

          <Step n="3" title="বাড়তি খরচ ও ছাড়" sub="না থাকলে খালি রাখুন। ভাড়া ও লেবার ক্রয়মূল্যে যোগ হবে" />
          <Card style={{ gap: 10 }}>
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <Input style={{ flex: 1 }} label="গাড়ি ভাড়া (৳)" money value={bill.transport} onChangeText={(t) => change({ transport: latin(t) })} />
              <Input style={{ flex: 1 }} label="লেবার (৳)" money value={bill.labour} onChangeText={(t) => change({ labour: latin(t) })} />
            </View>
            {carry ? <Select label="ভাড়া/লেবার কোথা থেকে দিলেন" value={carryAccount} onChange={(id) => change({ expense_account_id: id })} options={accounts.map((a) => ({ value: a.id, label: a.name }))} /> : null}
            <Input label="সাপ্লায়ারের ছাড় (৳)" money value={bill.discount} onChangeText={(t) => change({ discount: latin(t) })} />
            <PhotoField label="চালানের ছবি" value={bill.photo} onChange={(photo) => change({ photo })} />
            <Input label="নোট" value={bill.note} maxLength={250} onChangeText={(note) => change({ note })} />
          </Card>

          <Step n="4" title="টাকা দিন" sub="এখন কত দিলেন" />
          <Card style={{ gap: 8 }}>
            <Line label="পণ্যের দাম" value={money(subtotal)} />
            {num(bill.discount) ? <Line label="ছাড়" value={`−${money(num(bill.discount))}`} /> : null}
            {carry ? <Line label="ভাড়া ও লেবার" value={money(carry)} /> : null}
            {carry ? <Line label="মালের মোট খরচ" value={money(round(total + carry))} /> : null}
            <Line label="সাপ্লায়ারের বিল" value={money(total)} strong color={C.teal} />
            <Input label="সাপ্লায়ারকে এখন দিলেন (৳)" money value={bill.paid} onChangeText={(t) => change({ paid: latin(t) })} />
            {num(bill.paid) ? <Select label="কোন অ্যাকাউন্ট থেকে" value={account} onChange={(id) => change({ account_id: id })} options={accounts.map((a) => ({ value: a.id, label: a.name, sub: a.balance === null ? '' : money(a.balance) }))} /> : null}
            <Line label={due >= 0 ? 'সাপ্লায়ার পাবেন' : 'অগ্রিম যাবে'} value={money(Math.abs(due))} strong color={due > 0 ? C.red : C.green} />
          </Card>
          {can('purchase') || can('reports') ? <Button kind="plain" title="কেনার তালিকা" icon="format-list-bulleted" onPress={() => navigation.navigate('Purchases')} /> : null}
        </>
      )}
    </Screen>
  );
}
