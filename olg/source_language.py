"""Conservative synchronization of existing, literal Moodle translation keys."""
import difflib
import gettext
import io
import json
import re
import struct
from pathlib import Path
from .mmogame_po import PHP_STR, singular_po, JS_KEY


def mo_update(data, updates):
    # Preserve the original message IDs, plural IDs and metadata verbatim.
    magic = data[:4]
    endian = "<" if magic == b"\xde\x12\x04\x95" else ">" if magic == b"\x95\x04\x12\xde" else None
    if endian is None:
        raise ValueError("Invalid GNU MO catalog")
    _, version, count, ids, strings, _, _ = struct.unpack_from(endian+"7I",data)
    if version != 0:
        raise ValueError("Unsupported MO revision")
    entries={}
    for i in range(count):
        il,ioff=struct.unpack_from(endian+"2I",data,ids+8*i)
        sl,soff=struct.unpack_from(endian+"2I",data,strings+8*i)
        entries[data[ioff:ioff+il]]=data[soff:soff+sl]
    for key,(old,new) in updates.items():
        name=key.encode()
        if entries.get(name)!=old.encode():
            raise ValueError(f"MO key differs from Moodle reference: {key}")
        entries[name]=new.encode()
    keys=sorted(entries)
    size=len(keys); off=28+16*size
    a,b=bytearray(),bytearray(); ai,bi=[],[]
    for key in keys:
        ai.append((len(key),off+len(a)));a.extend(key+b"\0")
    for key in keys:
        val=entries[key];bi.append((len(val),off+len(a)+len(b)));b.extend(val+b"\0")
    out=struct.pack("<7I",0x950412de,0,size,28,28+8*size,0,0)+b"".join(struct.pack("<2I",*x) for x in ai+bi)+a+b
    parsed=gettext.GNUTranslations(io.BytesIO(out))
    for key,(_,new) in updates.items():
        if parsed.gettext(key)!=new:
            raise ValueError(f"MO verification failed: {key}")
    return bytes(out)


def literal_changes(previous,current):
    before=previous.decode("utf-8-sig").splitlines()
    after=current.decode("utf-8-sig").splitlines()
    changes={}
    for tag,i,j,k,l in difflib.SequenceMatcher(None,before,after,autojunk=False).get_opcodes():
        if tag=="equal":
            continue
        if tag!="replace" or j-i!=l-k:
            raise ValueError("Only existing single-line translation replacements are automatic")
        for a,b in zip(before[i:j],after[k:l]):
            ma=PHP_STR.fullmatch(a.strip());mb=PHP_STR.fullmatch(b.strip())
            if not ma or not mb or ma["key"]!=mb["key"] or ma["key"] in changes:
                raise ValueError("Not a single literal translation replacement")
            if '\\' in ma["value"] or '\\' in mb["value"] or any(x in mb["value"] for x in ("<",">","{$","\x00")):
                raise ValueError("Escaped text, HTML or placeholders require review")
            changes[ma["key"]]=(ma["value"],mb["value"])
    if not changes:
        raise ValueError("No recognized literal translation changes")
    return changes


def merge_language(rel, previous, current, desired):
    parts=Path(rel).parts
    if parts[0]!="lang" and not (parts[:3]==("type","quiz","lang")):
        raise ValueError("Game adapter language requires review")
    lang=parts[-2]
    locale={"el":"el","en":"en_US"}.get(lang)
    if locale is None:
        raise ValueError("Unsupported language")
    updates=literal_changes(previous,current)
    refs={m["key"] for p,data in desired.items() if p.endswith(".js") for m in JS_KEY.finditer(data.decode("utf-8-sig"))}
    if set(updates)-refs:
        raise ValueError("Non-shared or unregistered translation keys require review: "+", ".join(sorted(set(updates)-refs)))
    prefix=f"languages/octopus-learning-games-{locale}"
    po,mo=prefix+".po",prefix+".mo"
    text=desired[po].decode("utf-8-sig")
    old_values=singular_po(text)
    result={}
    for key,(old,new) in updates.items():
        if old_values.get(key)!=old:
            raise ValueError(f"WordPress translation differs from Moodle reference: {key}")
        literal=lambda value:json.dumps(value,ensure_ascii=False)
        old_line=f"msgid {literal(key)}\nmsgstr {literal(old)}"
        new_line=f"msgid {literal(key)}\nmsgstr {literal(new)}"
        if text.count(old_line)!=1:
            raise ValueError(f"Complex PO record: {key}")
        text=text.replace(old_line,new_line,1)
    result[po]=text.encode()
    result[mo]=mo_update(desired[mo],updates)
    seen=set()
    for path,data in desired.items():
        if not path.startswith(prefix+"-") or not path.endswith(".json"):
            continue
        blob=json.loads(data)
        changed=False
        for messages in blob.get("locale_data",{}).values():
            if not isinstance(messages,dict):continue
            for key,(old,new) in updates.items():
                if key not in messages:continue
                if messages[key] not in ([old],[new]):
                    raise ValueError(f"WP JSON translation differs: {path}: {key}")
                messages[key]=[new];seen.add(key);changed=True
        if changed:
            result[path]=(json.dumps(blob,ensure_ascii=False,indent=2)+"\n").encode()
    if seen!=set(updates):
        raise ValueError("Missing WordPress JavaScript translation catalog")
    return result
