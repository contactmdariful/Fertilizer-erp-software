import { View } from 'react-native';
import { download, get, post } from '../api';
import { disk, printHtml } from '../device';
import { date, money, num, qty, today, unit, uuid } from '../lib';
import { can, openForm, set, state, useStore } from '../store';
import { C } from '../theme';
import { Button, Card, Line, Loading, Problem, Screen, Segments, T, useLoad } from '../ui';
import { useState } from 'react';

const esc = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

function memoHtml(sale, app, size) {
  const width = size === 'A4' ? '190mm' : `${size === '58' ? 48 : 72}mm`;
  const row = (a, b, bold) => `<tr${bold ? ' class="b"' : ''}><td colspan="2">${a}</td><td class="n">${b}</td></tr>`;
  return `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>
@page{size:${size === 'A4' ? 'A4' : `${size}mm auto`};margin:${size === 'A4' ? '12mm' : '2mm'}}
body{font-family:'Hind Siliguri',sans-serif;width:${width};margin:0 auto;font-size:${size === '58' ? 10 : 12}px;color:#000}
h2{text-align:center;margin:0;font-size:1.5em}.c{text-align:center}table{width:100%;border-collapse:collapse;margin:6px 0}
td,th{padding:2px 0;border-bottom:1px dashed #999;text-align:left;vertical-align:top}.n{text-align:right;white-space:nowrap}.b td{font-weight:bold}
</style></head><body>
<h2>${esc(app.shop_name)}</h2><div class="c">${esc(app.shop_address)}</div><div class="c">${esc(app.shop_mobile)}</div>
<div class="c">মেমো ${sale.id} · ${date(sale.date)} · ${esc(sale.time)}</div><div class="c">${esc(sale.customer)} ${esc(sale.mobile)}</div>
${sale.status !== 'active' ? '<div class="c"><b>বাতিল</b></div>' : ''}
<table><tr><th>পণ্য</th><th class="n">পরিমাণ</th><th class="n">টাকা</th></tr>
${sale.items.map((i) => `<tr><td>${esc(i.name)}<br>${money(i.price)}</td><td class="n">${qty(i.qty)} ${i.kind === 'loose' ? 'কেজি' : ''}</td><td class="n">${money(i.total)}</td></tr>`).join('')}
${sale.discount ? row('ছাড়', `−${money(sale.discount)}`) : ''}${sale.extra ? row('ভাড়া/অন্যান্য', money(sale.extra)) : ''}
${row('মোট', money(sale.total), true)}${row('জমা', money(sale.paid))}${sale.due ? row('এই বিলে বাকি', money(sale.due)) : ''}
${sale.balance !== null ? row('বর্তমান মোট বকেয়া', money(sale.balance), true) : ''}
</table><div class="c">বিক্রেতা: ${esc(sale.staff)}</div><div class="c">${esc(app.memo_footer)}</div></body></html>`;
}

export default function Memo({ navigation, route }) {
  const { id } = route.params;
  const { app } = useStore();
  const [size, setSize] = useState(app.memo_size || '80');
  const { data: sale, error, reload } = useLoad(() => get(`sales/${id}`, {}, { quiet: true }), [id]);

  async function voidBill() {
    const done = await openForm({
      title: `মেমো ${id} বাতিল`,
      note: 'বাতিল করলে স্টক, বাকি ও টাকা আগের অবস্থায় ফিরবে।',
      fields: [{ key: 'reason', label: 'বাতিলের কারণ', type: 'textarea', required: true }],
      ok: 'বিল বাতিল করুন', danger: true,
      submit: (m) => post(`sales/${id}/void`, m),
    });
    if (done) reload();
  }

  /** Put the same goods back into the sale screen as a new bill. */
  function copy() {
    set({ warehouse: sale.warehouse_id });
    disk.write(`cart-${state.user.id}`, {
      uuid: uuid(), date: today(), payments: [], party: null,
      items: sale.items.map((i) => ({ variant_id: i.variant_id, name: i.name, kind: i.kind, qty: i.qty, amount: '', price: i.price, typed: true })),
    });
    navigation.popTo('Tabs', { screen: 'Sell' });
  }

  async function giveBack() {
    const accounts = (await get('accounts')).filter((a) => a.active);
    const items = sale.items.filter((i) => i.returnable > 0);
    const key = uuid();
    const done = await openForm({
      title: `মেমো ${id} থেকে ফেরত`,
      note: sale.party_id ? 'ফেরত পণ্যের দাম বকেয়া থেকে কমবে। নগদ ফেরত দিলে টাকার ঘরে লিখুন।' : 'নগদ ক্রেতা: পুরো দাম টাকা ফেরত যাবে।',
      fields: [
        ...items.map((i) => ({ key: `q${i.id}`, label: `${i.name} (সর্বোচ্চ ${qty(i.returnable)} ${unit(i.kind)})`, type: 'number' })),
        ...(sale.party_id ? [{ key: 'refund', label: 'নগদ ফেরত (৳)', type: 'money' }] : []),
        { key: 'refund_account_id', label: 'কোন অ্যাকাউন্ট থেকে', type: 'select', options: accounts.map((a) => ({ value: a.id, label: a.name })) },
        { key: 'damaged', label: 'মাল নষ্ট (স্টকে ফিরবে না)', type: 'checkbox' },
        { key: 'note', label: 'নোট' },
      ],
      model: { refund_account_id: accounts[0]?.id, damaged: false },
      ok: 'ফেরত নিন',
      submit: (m) => post(`sales/${id}/return`, {
        uuid: key, refund: num(m.refund), refund_account_id: m.refund_account_id, damaged: m.damaged, note: m.note,
        items: items.map((i) => ({ id: i.id, qty: num(m[`q${i.id}`]) })),
      }),
    });
    if (done) reload();
  }

  const active = sale?.status === 'active';
  return (
    <Screen title={`মেমো ${id}`} sub={sale ? `${date(sale.date)} · ${sale.time}` : ''} navigation={navigation} refresh={reload}>
      {error ? <Problem error={error} retry={reload} /> : !sale ? <Loading /> : (
        <>
          {!active ? <Card style={{ backgroundColor: C.redSoft }}><T color={C.red} weight="600">বাতিল বিল। কারণ: {sale.void_reason}</T></Card> : null}
          <Card style={{ padding: 16 }}>
            <T size={19} weight="700" style={{ textAlign: 'center' }}>{app.shop_name}</T>
            {app.shop_address || app.shop_mobile ? <T size={12.5} color={C.muted} style={{ textAlign: 'center' }}>{[app.shop_address, app.shop_mobile].filter(Boolean).join(' · ')}</T> : null}
            <View style={{ borderTopWidth: 1, borderColor: C.line, borderStyle: 'dashed', paddingTop: 8 }}>
              <T weight="700">{sale.customer}</T>
              <T size={12.5} color={C.muted}>{[sale.mobile, `বিক্রেতা: ${sale.staff}`].filter(Boolean).join(' · ')}</T>
            </View>
            {sale.items.map((i) => <Line key={i.id} label={`${i.name}\n${qty(i.qty)} ${unit(i.kind)} × ${money(i.price)}`} value={money(i.total)} />)}
            <View style={{ borderTopWidth: 1, borderColor: C.line, paddingTop: 6 }}>
              {sale.discount ? <Line label="ছাড়" value={`−${money(sale.discount)}`} /> : null}
              {sale.extra ? <Line label="ভাড়া/অন্যান্য" value={money(sale.extra)} /> : null}
              <Line label="মোট" value={money(sale.total)} strong />
              <Line label="জমা" value={money(sale.paid)} color={C.green} />
              {sale.due ? <Line label="এই বিলে বাকি" value={money(sale.due)} color={C.red} /> : null}
              {sale.balance !== null ? <Line label="বর্তমান মোট বকেয়া" value={money(sale.balance)} /> : null}
              {sale.note ? <T size={12.5} color={C.muted}>নোট: {sale.note}</T> : null}
            </View>
          </Card>

          <Segments value={size} onChange={setSize} options={[{ value: '58', label: '58mm' }, { value: '80', label: '80mm' }, { value: 'A4', label: 'A4' }]} />
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Button style={{ flex: 1 }} icon="printer-outline" title="প্রিন্ট" onPress={() => printHtml(memoHtml(sale, app, size))} />
            <Button style={{ flex: 1 }} kind="soft" icon="share-variant-outline" title="PDF পাঠান" onPress={() => download(`sales/${id}/pdf`, `memo-${id}.pdf`)} />
          </View>
          {can('sell') ? <Button kind="plain" icon="content-copy" title="কপি করে নতুন বিল" onPress={copy} /> : null}
          {active && can('return') && sale.items.some((i) => i.returnable > 0) ? <Button kind="plain" icon="keyboard-return" title="ফেরত নিন" onPress={giveBack} /> : null}
          {active && can('void') && sale.items.every((i) => i.returnable >= i.qty) ? <Button kind="danger" icon="cancel" title="বিল বাতিল করুন" onPress={voidBill} /> : null}
        </>
      )}
    </Screen>
  );
}
