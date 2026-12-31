// Customers, suppliers, dues, ledgers and money received or paid.
import { useRef, useState } from 'react';
import { Linking, View } from 'react-native';
import { download, get, post } from '../api';
import { date, money, monthStart, num, today, uuid } from '../lib';
import { PagedList } from '../list';
import { can, confirmAction, isOwner, openForm, toast, useStore } from '../store';
import { C } from '../theme';
import { Button, Card, Empty, HeaderButton, Input, Line, Loading, Problem, Row, Screen, Segments, T, useLoad } from '../ui';
import { DateField, PartyPicker } from '../form';

export async function payParty(party) {
  const customer = party.type === 'customer';
  const accounts = (await get('accounts')).filter((a) => a.active);
  const key = uuid();
  return openForm({
    title: customer ? `${party.name} থেকে আদায়` : `${party.name}-কে পেমেন্ট`,
    note: `${customer ? 'বকেয়া' : 'দেনা'}: ${money(party.balance)}`,
    fields: [
      { key: 'amount', label: 'টাকার পরিমাণ', type: 'money', required: true },
      { key: 'account_id', label: 'মাধ্যম', type: 'select', options: accounts.map((a) => ({ value: a.id, label: a.name })) },
      { key: 'date', label: 'তারিখ', type: 'date', max: today(), required: true },
      { key: 'note', label: 'নোট' },
    ],
    model: { amount: party.balance > 0 ? String(party.balance) : '', account_id: accounts[0]?.id, date: today() },
    ok: customer ? 'আদায় করুন' : 'পরিশোধ করুন',
    submit: (m) => post('payments', { ...m, amount: num(m.amount), uuid: key, party_id: party.id }),
  });
}

export function editParty(type, party) {
  const text = (v) => (v === null || v === undefined ? '' : String(v));
  return openForm({
    title: party ? 'তথ্য সম্পাদনা' : type === 'customer' ? 'নতুন কাস্টমার' : 'নতুন সাপ্লায়ার',
    fields: [
      { key: 'name', label: 'নাম', required: true },
      { key: 'mobile', label: 'মোবাইল', type: 'tel' },
      { key: 'address', label: 'ঠিকানা' },
      ...(isOwner() && type === 'customer' ? [{ key: 'credit_limit', label: 'বাকির সীমা (0 = সীমা নেই)', type: 'money' }] : []),
      ...(isOwner() && !party ? [{ key: 'opening', label: type === 'customer' ? 'আগের বকেয়া (৳)' : 'আগের দেনা (৳)', type: 'money' }] : []),
      ...(type === 'customer' ? [{ key: 'promise_date', label: 'টাকা দেওয়ার কথা (তারিখ)', type: 'date' }] : []),
      { key: 'sms_enabled', label: 'SMS পাঠানো যাবে', type: 'checkbox' },
      ...(isOwner() && party ? [{ key: 'active', label: 'চালু', type: 'checkbox' }] : []),
      { key: 'allow_duplicate', label: 'একই নম্বর আরেকজনের থাকলেও রাখুন', type: 'checkbox', show: (m) => !!m.mobile },
    ],
    model: party
      ? { name: party.name, mobile: text(party.mobile), address: text(party.address), credit_limit: text(party.credit_limit), promise_date: party.promise_date || '', sms_enabled: !!party.sms_enabled, active: !!party.active, allow_duplicate: false }
      : { sms_enabled: true, credit_limit: '' },
    submit: (m) => post(party ? `parties/${party.id}` : 'parties', { ...m, type, promise_date: m.promise_date || null }),
  });
}

function PartyList({ type, due, navigation, header, listRef, onChanged }) {
  const [q, setQ] = useState('');
  const customer = type === 'customer';
  const canPay = customer ? can('sell') || can('money') : can('money');
  const reload = () => { listRef.current?.reload(); onChanged?.(); };
  return (
    <PagedList ref={listRef} path="parties" params={{ type, q, due: due ? 1 : '' }} empty={due ? 'কোনো বাকি নেই' : 'কেউ নেই'}
      header={<>{header}<Input placeholder="নাম বা মোবাইল দিয়ে খুঁজুন" value={q} onChangeText={setQ} /></>}
      render={(r) => (
        <Row icon={customer ? 'account-outline' : 'truck-outline'} tone={customer ? 'teal' : 'blue'} title={r.name} off={!r.active}
          sub={[r.mobile, r.address, due && r.promise_date ? `দেওয়ার কথা ${date(r.promise_date)}` : ''].filter(Boolean).join(' · ')}
          value={r.balance ? money(Math.abs(r.balance)) : undefined} valueColor={r.balance > 0 ? (customer ? C.red : C.amber) : C.green}
          note={r.balance < 0 ? 'অগ্রিম' : undefined} noteTone="green" onPress={() => navigation.navigate('Party', { id: r.id })}>
          {due ? (
            <View style={{ flexDirection: 'row', gap: 8 }}>
              {canPay ? <Button style={{ flex: 1 }} small title={customer ? 'আদায় করুন' : 'পেমেন্ট দিন'} onPress={async () => (await payParty(r)) && reload()} /> : null}
              {r.mobile ? <Button small kind="soft" icon="phone" title="ফোন" onPress={() => Linking.openURL(`tel:${r.mobile}`)} /> : null}
            </View>
          ) : null}
        </Row>
      )} />
  );
}

export function Parties({ navigation, route }) {
  const [type, setType] = useState(route.params?.type || 'customer');
  const list = useRef(null);
  const canCustomer = can('sell') || can('money') || can('reports');
  const canSupplier = can('purchase') || can('money') || can('reports');
  const canEdit = (type === 'customer' ? can('sell') : can('purchase')) || can('money');
  const add = async () => (await editParty(type)) && list.current?.reload();
  return (
    <Screen title={type === 'customer' ? 'কাস্টমার' : 'সাপ্লায়ার'} navigation={navigation} scroll={false}
      actions={canEdit ? <HeaderButton label="নতুন যোগ করুন" icon="account-plus-outline" onPress={add} /> : null}>
      <PartyList key={type} listRef={list} type={type} navigation={navigation}
        header={canCustomer && canSupplier ? <Segments value={type} onChange={setType} options={[{ value: 'customer', label: 'কাস্টমার' }, { value: 'supplier', label: 'সাপ্লায়ার' }]} /> : null} />
    </Screen>
  );
}

/** Tab: who owes the shop, and whom the shop owes. */
export function Dues({ navigation }) {
  const { app } = useStore();
  const canCustomer = can('sell') || can('money') || can('reports');
  const canSupplier = can('purchase') || can('money') || can('reports');
  const [type, setType] = useState(canCustomer ? 'customer' : 'supplier');
  const list = useRef(null);
  const customer = type === 'customer';
  const { data: cards, reload } = useLoad(() => get('dashboard', {}, { quiet: true }).then((d) => d.cards), []);
  const report = customer ? 'due_customers' : 'payable_suppliers';
  const total = cards ? (customer ? cards.customer_due : cards.supplier_due) : undefined;

  async function remindAll() {
    const all = await get('parties', { type: 'customer', due: 1, per_page: 500 });
    const ids = all.data.filter((p) => p.mobile && p.sms_enabled).map((p) => p.id);
    if (!ids.length) return toast('তাগাদা পাঠানোর মতো নম্বর নেই', true);
    if (await confirmAction('তাগাদা SMS পাঠাবেন?', `${ids.length} জন বাকিদার কাস্টমার SMS পাবেন।`, 'পাঠান', false)) {
      const res = await post('parties/remind', { ids });
      toast(`${res.queued}টি SMS পাঠানো হচ্ছে`);
    }
  }

  return (
    <Screen title="বকেয়া ও দেনা" navigation={navigation} scroll={false}
      actions={(can('sell') || can('money')) ? <HeaderButton label="আদায়ের রসিদ" icon="history" onPress={() => navigation.navigate('Payments', { type })} /> : null}>
      {canCustomer || canSupplier ? (
        <PartyList key={type} listRef={list} type={type} due navigation={navigation} onChanged={reload}
          header={<>
            {canCustomer && canSupplier ? <Segments value={type} onChange={setType} options={[{ value: 'customer', label: 'কাস্টমারের বকেয়া' }, { value: 'supplier', label: 'সাপ্লায়ারের দেনা' }]} /> : null}
            {total !== undefined && total !== null ? (
              <Card style={{ backgroundColor: C.navy, borderColor: C.navy }}>
                <T color="#C9D4EA">{customer ? 'কাস্টমারের কাছে মোট পাবেন' : 'সাপ্লায়ার মোট পাবেন'}</T>
                <T size={28} weight="700" color="#fff">{money(total)}</T>
              </Card>
            ) : null}
            <View style={{ flexDirection: 'row', gap: 8 }}>
              {customer && app.sms_enabled && (can('money') || can('credit_sale')) ? <Button style={{ flex: 1 }} small kind="soft" icon="message-text-outline" title="সবাইকে তাগাদা" onPress={remindAll} /> : null}
              {can('reports') && can('export') ? <>
                <Button style={{ flex: 1 }} small kind="plain" icon="file-pdf-box" title="PDF" onPress={() => download(`reports/${report}/pdf`, `${customer ? 'বকেয়া' : 'দেনা'}.pdf`)} />
                <Button style={{ flex: 1 }} small kind="plain" icon="file-excel-box" title="Excel" onPress={() => download(`reports/${report}/xlsx`, `${customer ? 'বকেয়া' : 'দেনা'}.xlsx`)} />
              </> : null}
            </View>
          </>} />
      ) : <Empty text="এই পাতা দেখার অনুমতি নেই" icon="lock-outline" />}
    </Screen>
  );
}

export function Party({ navigation, route }) {
  const { id } = route.params;
  const { app } = useStore();
  const [from, setFrom] = useState(monthStart());
  const [to, setTo] = useState(today());
  const [shown, setShown] = useState(40);
  const { data, error, reload } = useLoad(() => get(`parties/${id}`, {}, { quiet: true }), [id]);
  const p = data?.party;
  const customer = p?.type === 'customer';
  const statement = (format) => download(`reports/statement_${p.type}/${format}`, `${p.name}.${format}`, { party_id: id, from, to });
  async function remind() {
    const res = await post('parties/remind', { ids: [Number(id)] });
    toast(res.queued ? 'SMS পাঠানো হচ্ছে' : 'SMS পাঠানো যায়নি', !res.queued);
  }
  const entries = data ? [...data.entries].reverse() : [];
  return (
    <Screen title={p?.name || 'হিসাব'} sub={p ? [p.mobile, p.address].filter(Boolean).join(' · ') : ''} navigation={navigation} refresh={reload}
      actions={p ? <HeaderButton label="সম্পাদনা" icon="pencil-outline" onPress={async () => (await editParty(p.type, p)) && reload()} /> : null}>
      {error ? <Problem error={error} retry={reload} /> : !p ? <Loading /> : (
        <>
          <Card style={{ alignItems: 'center' }}>
            <T color={C.muted}>{p.balance >= 0 ? (customer ? 'বকেয়া' : 'দেনা') : 'অগ্রিম'}</T>
            <T size={32} weight="700" color={p.balance > 0 ? C.red : C.green}>{money(Math.abs(p.balance))}</T>
          </Card>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            {(customer ? can('sell') || can('money') : can('money')) ? <Button style={{ flex: 2 }} icon="cash-plus" title={customer ? 'টাকা আদায়' : 'টাকা পরিশোধ'} onPress={async () => (await payParty(p)) && reload()} /> : null}
            {p.mobile ? <Button style={{ flex: 1 }} kind="soft" icon="phone" title="ফোন" onPress={() => Linking.openURL(`tel:${p.mobile}`)} /> : null}
          </View>
          {app.sms_enabled && customer && p.balance > 0 && p.mobile ? <Button kind="plain" icon="message-text-outline" title="তাগাদা SMS পাঠান" onPress={remind} /> : null}
          {(customer ? can('sell') : can('purchase')) || can('money') || can('reports') ? (
            <Card style={{ gap: 8 }}>
              <T weight="700">স্টেটমেন্ট</T>
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <View style={{ flex: 1 }}><DateField value={from} onChange={setFrom} /></View>
                <View style={{ flex: 1 }}><DateField value={to} onChange={setTo} /></View>
              </View>
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <Button style={{ flex: 1 }} small kind="plain" icon="file-pdf-box" title="PDF" onPress={() => statement('pdf')} />
                <Button style={{ flex: 1 }} small kind="plain" icon="file-excel-box" title="Excel" onPress={() => statement('xlsx')} />
              </View>
            </Card>
          ) : null}
          <T size={16} weight="700">লেনদেন</T>
          {!entries.length ? <Empty text="কোনো লেনদেন নেই" /> : entries.slice(0, shown).map((e, i) => (
            <Card key={i} onPress={e.ref_type === 'sale' ? () => navigation.navigate('Memo', { id: e.ref_id }) : undefined} style={{ paddingVertical: 10, gap: 2 }}>
              <Line label={`${date(e.date)} · ${e.note || ''}`} value={e.plus ? `+${money(e.plus)}` : `−${money(e.minus)}`} color={e.plus ? C.red : C.green} />
              <Line label={e.plus ? (customer ? 'নিয়েছেন' : 'কেনা') : customer ? 'দিয়েছেন' : 'পরিশোধ'} value={`ব্যালান্স ${money(e.balance)}`} />
            </Card>
          ))}
          {entries.length > shown ? <Button kind="soft" title="আরও দেখুন" onPress={() => setShown(shown + 60)} /> : null}
        </>
      )}
    </Screen>
  );
}

export function Payments({ navigation, route }) {
  const [type, setType] = useState(route.params?.type || 'customer');
  const list = useRef(null);
  const customer = type === 'customer';
  const canPay = customer ? can('sell') || can('money') : can('money');
  const choose = async (party) => {
    if (party && (await payParty({ ...party, type }))) list.current?.reload();
  };
  const cancel = async (row) => {
    const done = await openForm({
      title: `রসিদ ${row.id} বাতিল`, fields: [{ key: 'reason', label: 'কারণ', type: 'textarea', required: true }], ok: 'বাতিল করুন', danger: true,
      submit: (m) => post(`payments/${row.id}/void`, m),
    });
    if (done) list.current?.reload();
  };
  return (
    <Screen title={customer ? 'টাকা আদায়' : 'সাপ্লায়ার পেমেন্ট'} navigation={navigation} scroll={false}>
      <PagedList key={type} ref={list} path="payments" params={{ type }} empty="এখনো কিছু নেই"
        header={<>
          {can('money') ? <Segments value={type} onChange={setType} options={[{ value: 'customer', label: 'কাস্টমার থেকে আদায়' }, { value: 'supplier', label: 'সাপ্লায়ারকে পেমেন্ট' }]} /> : null}
          {canPay ? (
            <Card style={{ gap: 8 }}>
              <T weight="700">{customer ? 'কার কাছ থেকে টাকা নেবেন?' : 'কাকে টাকা দেবেন?'}</T>
              <PartyPicker key={type} type={type} value={null} onChange={choose} />
            </Card>
          ) : null}
        </>}
        render={(r) => (
          <Row icon={customer ? 'cash-plus' : 'cash-minus'} tone={customer ? 'green' : 'blue'} off={r.status === 'void'} title={r.party}
            sub={`রসিদ ${r.id} · ${date(r.date)} · ${r.account} · ${r.staff}${r.note ? ` · ${r.note}` : ''}`} value={money(r.amount)}
            note={r.status === 'void' ? 'বাতিল' : undefined}>
            {r.status === 'active' && can('void') ? <Button small kind="danger" title="বাতিল" style={{ alignSelf: 'flex-end' }} onPress={() => cancel(r)} /> : null}
          </Row>
        )} />
    </Screen>
  );
}
