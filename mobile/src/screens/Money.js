// Cash, bKash and bank accounts, expenses and the end-of-day count.
import { useRef, useState } from 'react';
import { Image, View } from 'react-native';
import { authHeaders, formData, get, post, url } from '../api';
import { date, money, num, today, uuid } from '../lib';
import { PagedList } from '../list';
import { can, isOwner, openForm } from '../store';
import { C } from '../theme';
import { Button, Card, Chip, Line, Loading, Problem, Row, Screen, Sheet, T, useLoad } from '../ui';

const ICON = { cash: 'cash', bkash: 'cellphone', nagad: 'cellphone', bank: 'bank-outline' };
const reasonForm = (title, path) => openForm({
  title, fields: [{ key: 'reason', label: 'কারণ', type: 'textarea', required: true }], ok: 'বাতিল করুন', danger: true,
  submit: (m) => post(path, m),
});
const MOVES = { transfer: 'স্থানান্তর', deposit: 'মালিকের জমা', withdraw: 'উত্তোলন' };
const ENTRIES = { sale: 'বিক্রি', collection: 'আদায়', payment: 'সাপ্লায়ার পেমেন্ট', purchase: 'কেনা', carrying: 'পরিবহন/লেবার', expense: 'খরচ', transfer: 'স্থানান্তর', deposit: 'মালিকের জমা', withdraw: 'উত্তোলন', sale_return: 'বিক্রি ফেরত', purchase_return: 'কেনা ফেরত', opening: 'শুরুর ব্যালান্স', cash_diff: 'গণনার পার্থক্য', void: 'বাতিল' };

export function Accounts({ navigation }) {
  const { data: accounts, error, reload } = useLoad(() => get('accounts', {}, { quiet: true }), []);
  const moves = useRef(null);
  const refresh = () => { reload(); moves.current?.reload(); };
  const total = (accounts || []).reduce((s, a) => s + (a.balance || 0), 0);

  async function edit(a) {
    const done = await openForm({
      title: a ? 'অ্যাকাউন্ট সম্পাদনা' : 'নতুন অ্যাকাউন্ট',
      fields: [
        { key: 'name', label: 'নাম', required: true },
        { key: 'type', label: 'ধরন', type: 'select', options: [{ value: 'cash', label: 'ক্যাশ' }, { value: 'bkash', label: 'বিকাশ' }, { value: 'nagad', label: 'নগদ' }, { value: 'bank', label: 'ব্যাংক' }] },
        ...(a ? [{ key: 'active', label: 'চালু', type: 'checkbox' }] : [{ key: 'opening', label: 'শুরুর ব্যালান্স (৳)', type: 'money' }]),
      ],
      model: a ? { name: a.name, type: a.type, active: a.active } : { type: 'cash' },
      submit: (m) => post(a ? `accounts/${a.id}` : 'accounts', { ...m, opening: num(m.opening) }),
    });
    if (done) reload();
  }
  async function move(type) {
    const options = accounts.filter((a) => a.active).map((a) => ({ value: a.id, label: a.name, sub: a.balance === null ? '' : money(a.balance) }));
    const key = uuid();
    const done = await openForm({
      title: { transfer: 'টাকা স্থানান্তর', deposit: 'মালিকের টাকা জমা', withdraw: 'মালিকের উত্তোলন' }[type],
      note: type === 'transfer' ? '' : 'এটি লাভ-ক্ষতিতে ধরা হয় না।',
      fields: [
        ...(type !== 'deposit' ? [{ key: 'from_account_id', label: 'কোথা থেকে', type: 'select', options }] : []),
        ...(type !== 'withdraw' ? [{ key: 'to_account_id', label: 'কোথায়', type: 'select', options }] : []),
        { key: 'amount', label: 'টাকা', type: 'money', required: true },
        { key: 'note', label: 'নোট' },
      ],
      model: { from_account_id: options[0]?.value, to_account_id: options[type === 'transfer' ? 1 : 0]?.value },
      submit: (m) => post('moves', { ...m, amount: num(m.amount), type, uuid: key }),
    });
    if (done) refresh();
  }

  return (
    <Screen title="ক্যাশ, বিকাশ, ব্যাংক" navigation={navigation} scroll={false}>
      <PagedList ref={moves} path="moves" empty="কোনো স্থানান্তর নেই"
        header={error ? <Problem error={error} retry={reload} /> : !accounts ? <Loading /> : (
          <>
            <Card style={{ backgroundColor: C.navy, borderColor: C.navy }}>
              <T color="#C9D4EA">মোট টাকা</T>
              <T size={28} weight="700" color="#fff">{money(total)}</T>
            </Card>
            {accounts.map((a) => (
              <Card key={a.id} onPress={() => navigation.navigate('Ledger', { account: a })} style={[{ flexDirection: 'row', alignItems: 'center', gap: 10 }, !a.active && { opacity: 0.55 }]}>
                <Chip icon={ICON[a.type]} size={38} />
                <View style={{ flex: 1 }}>
                  <T weight="600">{a.name}</T>
                  <T size={12} color={C.muted}>{a.active ? 'লেনদেন দেখতে চাপুন' : 'বন্ধ'}</T>
                </View>
                <T weight="700">{money(a.balance)}</T>
                {isOwner() ? <Button small kind="plain" title="বদল" onPress={() => edit(a)} /> : null}
              </Card>
            ))}
            {can('money') ? <Button icon="swap-horizontal" title="টাকা স্থানান্তর" onPress={() => move('transfer')} /> : null}
            {isOwner() ? (
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <Button style={{ flex: 1 }} small kind="soft" title="মালিকের জমা" onPress={() => move('deposit')} />
                <Button style={{ flex: 1 }} small kind="soft" title="উত্তোলন" onPress={() => move('withdraw')} />
                <Button style={{ flex: 1 }} small kind="plain" title="+ অ্যাকাউন্ট" onPress={() => edit()} />
              </View>
            ) : null}
            {can('money') ? <Button small kind="plain" icon="lock-check-outline" title="দিন বন্ধ / টাকা মিলানো" onPress={() => navigation.navigate('Closing')} /> : null}
            <T weight="700">স্থানান্তর ও মালিকের লেনদেন</T>
          </>
        )}
        render={(r) => (
          <Row icon="swap-horizontal" tone="blue" off={r.status === 'void'} title={MOVES[r.type]} sub={`${date(r.date)} · ${[r.from, r.to].filter(Boolean).join(' → ')}${r.note ? ` · ${r.note}` : ''}`} value={money(r.amount)} note={r.status === 'void' ? 'বাতিল' : undefined}>
            {r.status === 'active' && can('void') ? <Button small kind="danger" title="বাতিল" style={{ alignSelf: 'flex-end' }} onPress={async () => (await reasonForm('লেনদেন বাতিল', `moves/${r.id}/void`)) && refresh()} /> : null}
          </Row>
        )} />
    </Screen>
  );
}

export function Ledger({ navigation, route }) {
  const { account } = route.params;
  return (
    <Screen title={account.name} sub="লেনদেন" navigation={navigation} scroll={false}>
      <PagedList path={`accounts/${account.id}/ledger`} empty="কোনো লেনদেন নেই" render={(r) => (
        <Row title={ENTRIES[r.type] || r.type} sub={`${date(r.date)}${r.note ? ` · ${r.note}` : ''}`} value={r.in ? `+${money(r.in)}` : `−${money(r.out)}`} valueColor={r.in ? C.green : C.red} />
      )} />
    </Screen>
  );
}

export function Expenses({ navigation }) {
  const list = useRef(null);
  const [photo, setPhoto] = useState('');
  async function add() {
    const [a, w] = await Promise.all([get('accounts'), get('warehouses')]);
    const accounts = a.filter((x) => x.active);
    const key = uuid();
    const done = await openForm({
      title: 'খরচ লিখুন',
      fields: [
        { key: 'category', label: 'খরচের ধরন', required: true, suggest: ['দোকান ভাড়া', 'গুদাম ভাড়া', 'বেতন', 'বিদ্যুৎ বিল', 'পরিবহন', 'লেবার', 'আপ্যায়ন', 'মেরামত', 'অন্যান্য'] },
        { key: 'amount', label: 'টাকা', type: 'money', required: true },
        { key: 'account_id', label: 'মাধ্যম', type: 'select', options: accounts.map((x) => ({ value: x.id, label: x.name })) },
        { key: 'warehouse_id', label: 'গুদাম (ঐচ্ছিক)', type: 'select', options: [{ value: '', label: 'পুরো দোকান' }, ...w.map((x) => ({ value: x.id, label: x.name }))] },
        { key: 'date', label: 'তারিখ', type: 'date', max: today(), required: true },
        { key: 'attachment', label: 'ভাউচারের ছবি', type: 'file' },
        { key: 'note', label: 'নোট' },
      ],
      model: { account_id: accounts[0]?.id, warehouse_id: '', date: today() },
      submit: (m) => post('expenses', formData({ ...m, amount: num(m.amount), attachment: m.attachment?.file, uuid: key })),
    });
    if (done) list.current?.reload();
  }
  return (
    <Screen title="খরচ" navigation={navigation} scroll={false} footer={can('money') ? <Button icon="plus" title="খরচ লিখুন" onPress={add} /> : null}>
      <PagedList ref={list} path="expenses" empty="কোনো খরচ লেখা নেই" render={(r) => (
        <Row icon="receipt-text-outline" tone="amber" off={r.status === 'void'} title={r.category} sub={`${date(r.date)} · ${r.account} · ${r.staff}${r.note ? ` · ${r.note}` : ''}`} value={money(r.amount)} note={r.status === 'void' ? 'বাতিল' : undefined}>
          {r.attachment || (r.status === 'active' && can('void')) ? (
            <View style={{ flexDirection: 'row', gap: 8, justifyContent: 'flex-end' }}>
              {r.attachment ? <Button small kind="plain" icon="image-outline" title="ছবি" onPress={() => setPhoto(r.attachment)} /> : null}
              {r.status === 'active' && can('void') ? <Button small kind="danger" title="বাতিল" onPress={async () => (await reasonForm('খরচ বাতিল', `expenses/${r.id}/void`)) && list.current?.reload()} /> : null}
            </View>
          ) : null}
        </Row>
      )} />
      {photo ? (
        <Sheet title="ভাউচার" onClose={() => setPhoto('')}>
          <Image source={{ uri: url('file', { path: photo }), headers: authHeaders() }} style={{ height: 440 }} resizeMode="contain" />
        </Sheet>
      ) : null}
    </Screen>
  );
}

export function Closing({ navigation }) {
  const { data: accounts, reload } = useLoad(() => get('accounts', {}, { quiet: true }).then((a) => a.filter((x) => x.active)), []);
  const list = useRef(null);
  async function close(a) {
    const done = await openForm({
      title: `${a.name}: আজকের হিসাব বন্ধ`,
      note: `হিসাব অনুযায়ী থাকার কথা ${money(a.balance)}`,
      fields: [{ key: 'counted', label: 'গুনে যা পেলেন (৳)', type: 'money', required: true }, { key: 'note', label: 'পার্থক্য থাকলে কারণ' }],
      model: {},
      ok: 'দিন বন্ধ করুন',
      submit: (m) => post('closings', { account_id: a.id, counted: num(m.counted), note: m.note }),
    });
    if (done) { reload(); list.current?.reload(); }
  }
  return (
    <Screen title="দিন বন্ধ" sub="দিন শেষে টাকা গুনে মিলিয়ে নিন" navigation={navigation} scroll={false}>
      <PagedList ref={list} path="closings" empty="এখনো কোনো দিন বন্ধ করা হয়নি"
        header={<>
          {!accounts ? <Loading /> : accounts.map((a) => (
            <Card key={a.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
              <View style={{ flex: 1 }}><T weight="600">{a.name}</T><T size={18} weight="700">{money(a.balance)}</T></View>
              <Button small title="মিলিয়ে বন্ধ করুন" onPress={() => close(a)} />
            </Card>
          ))}
          <T size={12.5} color={C.muted}>বন্ধ করা আগের দিনের তারিখে স্টাফ আর কিছু লিখতে পারবে না।</T>
        </>}
        render={(r) => (
          <Card style={{ paddingVertical: 10, gap: 2 }}>
            <T weight="600">{date(r.date)} · {r.account} · {r.staff}</T>
            <Line label="হিসাবে / গণনায়" value={`${money(r.system)} / ${money(r.counted)}`} />
            <Line label={r.note || 'পার্থক্য'} value={money(r.difference)} color={r.difference < 0 ? C.red : C.green} />
          </Card>
        )} />
    </Screen>
  );
}
