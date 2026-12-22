import{r as p,j as n,c as _t}from"./index-Bk8vT4bD.js";import{u as Nt,A as Ot,m as it,a as Dt,b as st}from"./arrow-up-CPkB0FwZ.js";import{S as Ut}from"./sparkles-CvoYp9px.js";import{c as re,X as It,M as Bt,C as qt}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const bt={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};bt.node;const Wt=re(bt),St={name:"mic-off",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M15 9.34V5a3 3 0 0 0-5.68-1.33",key:"1gzdoj"}],["path",{d:"M16.95 16.95A7 7 0 0 1 5 12v-2",key:"cqa7eg"}],["path",{d:"M18.89 13.23A7 7 0 0 0 19 12v-2",key:"16hl24"}],["path",{d:"m2 2 20 20",key:"1ooewy"}],["path",{d:"M9 9v3a3 3 0 0 0 5.12 2.12",key:"r2i35w"}]]};St.node;const Yt=re(St),kt={name:"mic",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M19 10v2a7 7 0 0 1-14 0v-2",key:"1vc78b"}],["rect",{x:"9",y:"2",width:"6",height:"13",rx:"3",key:"s6n7sd"}]]};kt.node;const Gt=re(kt),At={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};At.node;const Kt=re(At),Tt={name:"square",size:24,node:[["rect",{width:"18",height:"18",x:"3",y:"3",rx:"2",key:"afitv7"}]]};Tt.node;const Xt=re(Tt),Et={name:"volume-2",size:24,node:[["path",{d:"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z",key:"uqj9uw"}],["path",{d:"M16 9a5 5 0 0 1 0 6",key:"1q6k2b"}],["path",{d:"M19.364 18.364a9 9 0 0 0 0-12.728",key:"ijwkga"}]]};Et.node;const Vt=re(Et),Rt={name:"volume-x",size:24,node:[["path",{d:"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z",key:"1p7khw"}],["path",{d:"m16.5 14.5 5-5",key:"cul3yw"}],["path",{d:"m16.5 9.5 5 5",key:"1akey5"}]]};Rt.node;const Jt=re(Rt);function Ht(t){let i=t;return()=>{i=i+1831565813|0;let c=Math.imul(i^i>>>15,1|i);return c=c+Math.imul(c^c>>>7,61|c)^c,((c^c>>>14)>>>0)/4294967296}}const $t=t=>Math.min(1,Math.max(0,t));function $e(t,i,c){const f=$t((c-t)/(i-t));return f*f*(3-2*f)}function Le(t,i,c){const f=Math.max(c-Math.abs(t-i),0)/c;return Math.max(t,i)+f*f*c*.25}function Pt(t){const i=Math.hypot(t[0],t[1],t[2])||1;return[t[0]/i,t[1]/i,t[2]/i]}function Mt(t,i){const c=new Float32Array(t*3),f=new Float32Array(t*3);for(let m=0;m<t;m++){const[b,w]=i(m);c.set(b,m*3),f.set(w,m*3)}return{pos:c,nor:f}}const Fe=1,Qt=-1.1,be=.05,Qe=.16,xe=-.1;function de(t){const i=(t-.5)/.5;let c=0,f=0;if(Math.abs(i)<1){const w=Math.sqrt(1-i*i);c=.37*w*(1+.3*i),f=.42*w*(1+.2*i)}let m=0,b=0;if(t<.3){const w=Qe+(xe-t)*1.9;m=-Le(-Le(Qe,w,.16),-1,.3),b=Qe+.14*$e(xe,xe-.5,t)}return{rx:Le(c,m,.03),rz:Le(f,b,.03),cz:-.03+.07*$e(-.1,.25,t),n:2+.6*$e(xe-.05,xe-.55,t)}}function we(t,i){const{rx:c,rz:f,cz:m,n:b}=de(t),w=Math.cos(i),e=Math.sin(i),v=2/b;return[c*Math.sign(w)*Math.abs(w)**v,t,m+f*Math.sign(e)*Math.abs(e)**v]}function Zt(t){const i=Ht(7),c=600,f=(Fe-Qt)/c,m=new Float32Array(c);let b=0;for(let e=0;e<c;e++){const v=de(Fe-e*f),k=de(Fe-(e+1)*f),l=v.rx+v.rz+k.rx+k.rz,h=Math.hypot(f,(k.rx+k.rz-v.rx-v.rz)/2);b+=l*h,m[e]=b}const w=.004;return Mt(t,()=>{const e=i()*b;let v=0,k=c-1;for(;v<k;){const I=v+k>>1;m[I]<e?v=I+1:k=I}const l=Fe-(v+i())*f,{rx:h,rz:u}=de(l),F=Math.max(h,u)||1;let S=0;for(let I=0;I<12;I++){S=i()*Math.PI*2;const ee=Math.hypot(h*Math.sin(S),u*Math.cos(S));if(i()*F<=ee)break}const P=we(l,S),U=we(l,S+w),g=we(l,S-w),O=we(l+w,S),j=we(l-w,S),T=[U[0]-g[0],U[1]-g[1],U[2]-g[2]],E=[O[0]-j[0],O[1]-j[1],O[2]-j[2]];let M=Pt([T[1]*E[2]-T[2]*E[1],T[2]*E[0]-T[0]*E[2],T[0]*E[1]-T[1]*E[0]]);return P[0]*M[0]+(Math.max(0,l-.5)+.05)*M[1]+(P[2]-de(l).cz)*M[2]<0&&(M=[-M[0],-M[1],-M[2]]),P[1]+=be,[P,M]})}const Z={x:.15,y:be+.47,halfWidth:.066,halfHeight:.02};function eo(t){const i=Ht(83);return Mt(t,c=>{const f=c%2===0?1:-1;let m=0,b=0;do m=i()*2-1,b=i()*2-1;while(Math.abs(b)>(1-m*m)**.7);const w=f*(Z.x+m*Z.halfWidth),e=Z.y+b*Z.halfHeight+.012*m,{rx:v,rz:k,cz:l,n:h}=de(e-be),F=(1-Math.min(.999,Math.abs(w)/v)**h)**(1/h),S=l+k*F+.006;return[[w,e,S],Pt([w/(v*v),0,k*F/(k*k)])]})}const to=-.72,oo=1,no=`
attribute vec3 aPos;
attribute vec3 aNor;
attribute vec3 aSeed;
attribute float aKind;  // 0: the surface. 1: an eye. 2: a halo ring. 3: an arm. 4: a hand.
attribute vec3 aArm;    // limbs only. x: how far along (0 shoulder..1 hand, or along a line/ring), y: around or across, z: which arm (0 right, 1 left)

uniform vec2 uCenter;
uniform vec2 uScale;
uniform float uSize;
uniform float uTime;

uniform vec2 uBody;     // yaw, pitch of the whole figure
uniform vec2 uHead;     // extra yaw, pitch of the head, bending at the neck
uniform float uRoll;    // sideways tilt of the head, bending at the neck
uniform vec3 uPointer;  // xy: where it is, in shape units; z: presence 0..1
uniform vec2 uRipple;   // seconds since it started, strength

uniform float uListen;
uniform float uThink;
uniform float uGrid;
uniform float uRows;
uniform float uBars;
uniform float uVoice;
uniform float uEyes;
uniform float uHalo;
uniform float uHaloStyle;   // which ring: see the HALO block
uniform float uSpeak;
uniform float uGlitch;
uniform float uSleep;
uniform float uShed;
uniform float uLevel;   // how loud the microphone is right now, 0..1
uniform vec2 uMouth;    // x: how open, 0..1, or below 0 when nothing drives it; y: width, 1 = neutral

uniform vec4 uArmA0;    // hand x, hand y, reach, bend
uniform vec4 uArmA1;
uniform vec4 uArmB0;    // line end x, line end y, line, ring
uniform vec4 uArmB1;
uniform vec4 uArmC0;    // dust, warm, occlude, -
uniform vec4 uArmC1;
uniform vec4 uRect0;    // the rectangle a ring goes round: left, top, right, bottom (y up)
uniform vec4 uRect1;
uniform vec4 uOcc;      // the rectangle the figure stands behind, same order
uniform vec2 uOccOn;    // x: how hidden the bust is inside it, y: the band limbs show in
uniform vec4 uHug;      // the rectangle the body pours itself round: left, top, right, bottom (y up)
uniform vec3 uHugOn;    // x: how far round the frame has grown, y: the scan line across it, z: the scan line's height
uniform vec3 uHugFlow;  // x: how much the frame is moving, 0 still..1 flowing; y: how far it has flowed; z: its corner radius
uniform float uPx;      // one CSS pixel, in shape units
uniform float uDpr;
uniform float uDensity; // light per grain; less when the figure is drawn small

varying float vAlpha;
varying vec3 vColor;

const float CAMERA = 5.0;
const float CHIN = ${be.toFixed(3)};
const float HUG_CUT = ${to.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${Z.x.toFixed(3)}, ${Z.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${Z.halfWidth.toFixed(3)}, ${Z.halfHeight.toFixed(3)});

float hash(float n) {
  return fract(sin(n * 12.9898) * 43758.5453);
}

vec2 roundRect(float s, vec4 r, float k) {
  vec2 c = vec2(r.x + r.z, r.y + r.w) * 0.5;
  vec2 h = max(vec2(r.z - r.x, r.y - r.w) * 0.5, vec2(0.0001));
  k = min(k, min(h.x, h.y));
  float sx = h.x - k;
  float sy = h.y - k;
  float arc = 1.5708 * k;
  float total = 4.0 * sx + 4.0 * sy + 4.0 * arc;
  float d = fract(s) * total;
  float e1 = sy;
  float e2 = e1 + arc;
  float e3 = e2 + 2.0 * sx;
  float e4 = e3 + arc;
  float e5 = e4 + 2.0 * sy;
  float e6 = e5 + arc;
  float e7 = e6 + 2.0 * sx;
  float e8 = e7 + arc;
  vec2 q = vec2(-h.x, -sy + d - e8);
  if (d < e1) q = vec2(-h.x, d);
  else if (d < e2) q = vec2(-sx, sy) + k * vec2(cos(3.1416 - (d - e1) / k), sin(3.1416 - (d - e1) / k));
  else if (d < e3) q = vec2(-sx + d - e2, h.y);
  else if (d < e4) q = vec2(sx, sy) + k * vec2(cos(1.5708 - (d - e3) / k), sin(1.5708 - (d - e3) / k));
  else if (d < e5) q = vec2(h.x, sy - (d - e4));
  else if (d < e6) q = vec2(sx, -sy) + k * vec2(cos(-(d - e5) / k), sin(-(d - e5) / k));
  else if (d < e7) q = vec2(sx - (d - e6), -h.y);
  else if (d < e8) q = vec2(-sx, -sy) + k * vec2(cos(-1.5708 - (d - e7) / k), sin(-1.5708 - (d - e7) / k));
  return c + q;
}

vec3 turn(vec3 v, vec2 by) {
  float cy = cos(by.x);
  float sy = sin(by.x);
  float cp = cos(by.y);
  float sp = sin(by.y);
  vec3 a = vec3(cy * v.x + sy * v.z, v.y, -sy * v.x + cy * v.z);
  return vec3(a.x, cp * a.y - sp * a.z, sp * a.y + cp * a.z);
}

void main() {
  vec3 n0 = normalize(aNor + 0.0001);

  float surface = 1.0 - step(0.5, aKind);
  float isEye = step(0.5, aKind) * (1.0 - step(1.5, aKind));
  float isRing = step(1.5, aKind) * (1.0 - step(2.5, aKind));
  float isTube = step(2.5, aKind) * (1.0 - step(3.5, aKind));
  float isHand = step(3.5, aKind);
  float isLimb = isTube + isHand;

  float hy = aPos.y - CHIN;                    // height above the chin
  float head = smoothstep(0.08, 0.26, hy);     // 1 on the head, 0 on the body
  float front = smoothstep(0.0, 0.6, n0.z);    // 1 on the side that faces out
  float around = atan(aPos.x, aPos.z);         // angle about the spine

  float glow = 0.0;
  float lift = 0.0;

  glow += uListen * head * front * 0.16;

  float reach = distance(aPos, vec3(0.0, CHIN + 0.5, 0.35));
  float ring = exp(-pow((reach - uRipple.x * 1.7) * 8.0, 2.0)) * exp(-uRipple.x * 2.2) * uRipple.y;
  glow += ring * 0.8;
  lift += ring * 0.05;

  float band = floor(hy * 10.0);
  float speed = (hash(band) - 0.5) * 5.0;
  float streak = pow(0.5 + 0.5 * sin(around * 2.0 + uTime * speed + hash(band + 7.0) * 6.283), 5.0);
  float climb = pow(0.5 + 0.5 * sin(aPos.y * 7.0 - uTime * 4.5), 10.0);
  glow += uThink * mix(climb * 0.55, streak * 1.1, head);
  lift += uThink * head * streak * 0.035 * (0.5 + aSeed.z);

  float lat = smoothstep(0.9, 1.0, abs(sin(hy * 22.0)));
  float lon = smoothstep(0.9, 1.0, abs(sin(around * 4.0 + uTime * 0.5)));
  glow += uGrid * max(lat, lon) * mix(0.35, 1.0, head) * 0.9;

  float row = floor(aPos.y * 14.0);
  float inked = step(fract(aPos.y * 14.0), 0.3) * step(0.12, hash(row + 3.0));
  float belowChin = CHIN - aPos.y;
  float pageHalf = max(
    0.4 * smoothstep(0.1, -0.05, belowChin),
    clamp(0.16 + (belowChin - 0.1) * 1.9, 0.2, 1.0)
  );
  float across = mix(aPos.x / (pageHalf * 1.8), around / 3.7, head) + 0.5;
  float text = inked * step(0.0, across) * step(across, 0.7 + 0.3 * hash(row));
  float page = mix(front, smoothstep(-0.45, 0.0, n0.z), head);
  float pass = min(fract(uTime * 0.28) / 0.6, 1.0);
  float beamY = 1.15 - pass * 2.4;
  float beam = exp(-pow((aPos.y - beamY) * 14.0, 2.0));
  float ink = mix(0.62, 0.34, head);
  glow += uRows * page * (text * smoothstep(beamY, beamY + 0.05, aPos.y) * ink + beam * 0.5);

  float cell = aPos.x * 8.0 + 0.5;
  float level = -1.0 + (0.45 + 0.55 * (0.5 + 0.5 * sin(uTime * 1.6 + hash(floor(cell)) * 6.283))) * 2.0;
  float inColumn = step(0.18, fract(cell));
  float cap = exp(-pow((aPos.y - level) * 18.0, 2.0));
  glow += uBars * front * inColumn * (step(aPos.y, level) * 0.4 + cap * 0.9);

  float heard = distance(vec3(abs(aPos.x), aPos.yz), vec3(0.34, CHIN + 0.5, 0.0));
  float spread = pow(0.5 + 0.5 * sin(heard * 26.0 - uTime * 6.0), 4.0) * exp(-heard * 0.9);
  float entry = exp(-heard * heard * 40.0);
  glow += uVoice * (spread * (1.1 + uLevel * 1.5) + entry * (0.4 + uLevel * 0.9));
  lift += uVoice * spread * uLevel * 0.08;

  float blinkAt = fract(uTime * 0.23);
  float shut = smoothstep(0.0, 0.03, blinkAt) * (1.0 - smoothstep(0.03, 0.09, blinkAt));
  float open = uEyes * (1.0 - 0.93 * shut);
  float stop = floor(fract(uTime * 0.42) * 5.0) / 4.0;
  float gaze = (stop - 0.5) * 0.05 * uEyes;
  vec3 home = aPos;
  if (isEye > 0.5) {
    home.y = EYE.y + (home.y - EYE.y) * open;
    home.x += gaze;
  }
  float eyeSide = sign(aPos.x - gaze + 0.0001);
  vec2 fromEye = vec2(abs(aPos.x - gaze) - EYE.x, aPos.y - EYE.y);
  vec2 eyeSq = EYE_HALF * EYE_HALF;
  float halo = exp(-(fromEye.x * fromEye.x / (3.2 * eyeSq.x) + fromEye.y * fromEye.y / (10.0 * eyeSq.y)));
  float drawn = open * exp(-(fromEye.x * fromEye.x / (2.0 * eyeSq.x) + fromEye.y * fromEye.y / (4.4 * eyeSq.y))) * front * head * surface;
  float lineX = clamp(fromEye.x, -EYE_HALF.x * 0.8, EYE_HALF.x * 0.8);
  float outer = smoothstep(EYE.x - 1.7 * EYE_HALF.x, EYE.x - 0.9 * EYE_HALF.x, abs(aPos.x - gaze));
  float bridge = exp(-(aPos.x * aPos.x / (0.5 * EYE.x * EYE.x) + fromEye.y * fromEye.y / (14.0 * eyeSq.y)));
  home.x += eyeSide * (lineX - fromEye.x) * drawn * 0.55 * outer;
  home.y -= fromEye.y * drawn * 0.55 * outer;
  glow += drawn * 0.7 + open * (halo * 0.45 + bridge * 0.22) * front * head * surface;
  lift -= open * halo * outer * front * head * 0.03;
  vec2 inEye = vec2(abs(aPos.x) - EYE.x, aPos.y - EYE.y) / EYE_HALF;
  float core = exp(-(inEye.x * inEye.x * 1.1 + inEye.y * inEye.y * 2.6));

  float spoken = step(0.0, uMouth.x);
  float babble = abs(sin(uTime * 7.0) * sin(uTime * 2.3 + 1.0)) * (0.6 + 0.4 * sin(uTime * 13.0));
  float mouthHalf = mix(0.21, 0.085 * mix(1.0, uMouth.y, 0.35), spoken);
  float mouthX = aPos.x / mouthHalf;
  float lips = max(0.0, 1.0 - abs(mouthX));
  float waveform = (0.01 + 0.075 * babble * abs(sin(aPos.x * 46.0 + uTime * 9.0))) * lips;
  float slit = (0.005 + 0.024 * max(uMouth.x, 0.0)) * max(0.0, 1.0 - mouthX * mouthX);
  float wave = mix(waveform, slit, spoken);
  float mouthY = abs(aPos.y - (CHIN + 0.3));
  glow += uSpeak * step(mouthY, wave) * front * surface * mix(1.3, 0.6, spoken);

  float slice = floor(aPos.y * 16.0);
  float beat = floor(uTime * 7.0);
  float slip = (hash(slice + beat * 1.7) - 0.5) * step(0.72, hash(slice * 3.1 + beat));
  home.x += uGlitch * slip * 0.22 * surface;
  glow += uGlitch * abs(slip) * 0.9;

  home *= 1.0 + uSleep * 0.012 * sin(uTime * 1.2);

  float leaving = uShed * step(aSeed.x, 0.32) * head * surface * smoothstep(0.1, 0.3, abs(aPos.x));
  float trip = fract(uTime * 0.25 + aSeed.y);
  home += leaving * 0.9 * vec3(
    sign(aPos.x) * trip * (0.5 + aSeed.z),
    trip * trip * 0.35 + (aSeed.z - 0.5) * trip * 0.3,
    (aSeed.x - 0.16) * trip
  );
  glow += leaving * (1.0 - trip) * 0.6;
  float fade = 1.0 - leaving * trip;

  float isDisc = step(0.5, uHaloStyle) * step(uHaloStyle, 1.5);
  float isComet = step(1.5, uHaloStyle) * step(uHaloStyle, 2.5);
  float isCrown = step(2.5, uHaloStyle);
  float ringTip = 0.22 - 0.02 * isDisc - 0.14 * isCrown;
  float ringSwing = uTime * (0.45 - 0.15 * isDisc - 0.2 * isComet - 0.15 * isCrown);
  vec3 ringAxis = vec3(sin(ringTip) * cos(ringSwing), cos(ringTip), sin(ringTip) * sin(ringSwing));
  vec3 ringU = normalize(cross(vec3(0.0, 1.0, 0.0), ringAxis));
  vec3 ringV = cross(ringAxis, ringU);
  vec3 ringC = vec3(0.0, CHIN + 1.17 + 0.04 * isDisc + 0.03 * isCrown + 0.015 * sin(uTime * 0.9), 0.0);
  float ringR = uHalo * (0.42 + 0.08 * isDisc - 0.15 * isCrown);
  float ringHalf = 0.016 + 0.08 * isDisc - 0.004 * isCrown;   // half the band's width
  float cometSpeed = 0.32;

  vec3 fromRing = aPos - ringC;
  float off = dot(fromRing, ringAxis);
  vec3 inPlane = fromRing - off * ringAxis;
  float gap = max(abs(length(inPlane) - ringR) - ringHalf, 0.0);
  float shine = exp(-(gap * gap + off * off) / 0.03);
  float castTail = pow(fract(atan(dot(inPlane, ringV), dot(inPlane, ringU)) / 6.283 - uTime * cometSpeed), 2.5);
  glow += uHalo * surface * shine * mix(0.45, 1.3 * castTail, isComet);

  float trail = 0.0;
  if (isRing > 0.5) {
    float angle = aSeed.x * 6.283;
    float across = aSeed.y * 2.0 - 1.0;              // -1 inner edge, 1 outer
    float run = fract(aSeed.x - uTime * cometSpeed);
    float tail = pow(run, 2.5);
    float width = ringHalf * mix(1.0, (0.25 + 1.5 * tail) * sqrt(smoothstep(1.0, 0.965, run)), isComet);
    float radius = ringR + uHalo * across * width;
    home = ringC
      + radius * (cos(angle) * ringU + sin(angle) * ringV)
      + ringAxis * (aSeed.z - 0.5) * 0.008;

    float body = 1.0 - across * across;
    float band = body * (0.7 + 0.2 * sin(angle - uTime * 1.1));
    float groove = smoothstep(-0.2, 0.3, sin(across * 11.0 + 1.0));
    float disc = (0.05 + 0.17 * groove) * (1.0 - 0.45 * aSeed.y) * smoothstep(1.0, 0.8, abs(across));
    float comet = body * (0.04 + 1.5 * tail);
    float crown = body * (0.8 + 0.15 * sin(uTime * 1.6));
    trail = uHalo * mix(mix(mix(band, disc, isDisc), comet, isComet), crown, isCrown);

    vec2 inHead = vec2(home.x / 0.48, (home.y - CHIN - 0.52) / 0.56);
    float hidden = smoothstep(0.02, -0.06, home.z) * smoothstep(1.0, 0.86, dot(inHead, inHead));
    trail *= (1.0 - hidden) * mix(0.55, 1.0, smoothstep(-0.3, 0.2, home.z));
  }

  float side = aArm.z;
  float sx = 1.0 - 2.0 * side;
  vec4 armA = mix(uArmA0, uArmA1, side);
  vec4 armB = mix(uArmB0, uArmB1, side);
  vec4 armC = mix(uArmC0, uArmC1, side);
  vec4 armR = mix(uRect0, uRect1, side);
  vec2 shoulder = turn(vec3(sx * 0.8, CHIN - 0.66, 0.0), uBody).xy;
  vec2 restHand = shoulder + vec2(sx * 0.12, -1.1);
  vec2 hand = mix(restHand, armA.xy, armA.z);
  vec2 limb = hand - shoulder;
  float reachLen = max(length(limb), 0.0001);
  vec2 outward = vec2(-limb.y, limb.x) / reachLen * sx;
  vec2 elbow = (shoulder + hand) * 0.5 + outward * mix(0.06, armA.w, armA.z) * reachLen;
  float along = aArm.x;
  vec2 spine = mix(mix(shoulder, elbow, along), mix(elbow, hand, along), along);
  vec2 heading = normalize(mix(elbow - shoulder, hand - elbow, along) + 0.00001);
  vec2 sideways = vec2(-heading.y, heading.x);
  float phi = aArm.y * 6.283;
  float girth = mix(0.075, 0.05, along);
  vec3 tubeP = vec3(spine + sideways * cos(phi) * girth, 0.05 + sin(phi) * girth);
  vec3 tubeN = vec3(sideways * cos(phi), sin(phi));

  vec3 knotDir = normalize(aSeed - 0.5 + 0.0001);
  vec3 knot = knotDir * 0.05 * pow(aArm.y, 0.33);
  vec2 handP = hand + knot.xy;
  float dusty = step(0.45, aSeed.x) * armC.x;
  float lineW = smoothstep(along * 0.5, along * 0.5 + 0.5, armB.z) * (1.0 - dusty);
  vec2 run = armB.xy - hand;
  vec2 runN = vec2(-run.y, run.x) / max(length(run), 0.0001);
  float glowGrain = step(aSeed.z, 0.25);
  vec2 lineP = hand + run * along + runN * (aArm.y - 0.5) * uPx * mix(2.2, 16.0, glowGrain);
  float ringW = smoothstep(along * 0.6, along * 0.6 + 0.4, armB.w);
  vec2 ringP = roundRect(along + 0.01 * sin(uTime * 0.6), armR, 10.0 * uPx)
    + (vec2(aArm.y, aSeed.z) - 0.5) * uPx * 4.0;
  float age = fract(uTime * 1.3 + aSeed.y * 5.0);
  vec2 puff = (vec2(aSeed.z, aArm.y) - 0.5) * 2.0;
  vec2 dustP = hand + (puff * 14.0 + vec2(-22.0, 12.0) * age) * age * uPx;
  vec2 extP = mix(mix(handP, lineP, lineW), ringP, ringW);
  extP = mix(extP, dustP, dusty);

  vec3 drift = vec3(
    sin(uTime * (0.5 + aSeed.x) + aSeed.y * 6.283),
    cos(uTime * (0.4 + aSeed.y) + aSeed.z * 6.283),
    sin(uTime * (0.45 + aSeed.z) + aSeed.x * 6.283)
  );
  vec3 p = home + (drift * 0.007 + n0 * lift) * surface;

  float bend = smoothstep(-0.05, 0.3, hy);
  vec3 pivot = vec3(0.0, CHIN + 0.02, 0.0);
  p = turn(p - pivot, uHead * bend);
  vec3 n = turn(n0, uHead * bend);
  float cr = cos(uRoll * bend);
  float sr = sin(uRoll * bend);
  p = vec3(cr * p.x - sr * p.y, sr * p.x + cr * p.y, p.z) + pivot;
  n = vec3(cr * n.x - sr * n.y, sr * n.x + cr * n.y, n.z);
  p = turn(p, uBody);
  n = turn(n, uBody);

  vec3 limbP = mix(tubeP + vec3(drift.xy * 0.004, 0.0), vec3(extP, knot.z * (1.0 - max(lineW, ringW))), isHand) + aPos;
  p = mix(p, limbP, isLimb);
  n = mix(n, mix(tubeN, knotDir, isHand), isLimb);

  const float FILLET_X = 0.4;
  const float FILLET_Y = 0.26;
  const float BUST_HALF = 1.1;
  float filletU = clamp(1.0 - (p.y - HUG_CUT) / FILLET_Y, 0.0, 1.0);
  float flare = FILLET_X * (1.0 - sqrt(1.0 - filletU * filletU));
  p.x *= 1.0 + flare / BUST_HALF * surface * (1.0 - isLimb) * uHugOn.x;

  float persp = CAMERA / (CAMERA - p.z);
  vec2 screen = p.xy * persp;

  float hugPick = fract(aSeed.x * 17.3 + aSeed.y * 5.1);
  float hugGrain = surface * max(step(aPos.y, HUG_CUT - HUG_SINK), step(hugPick, 0.26));
  vec2 hugMid = vec2(uHug.x + uHug.z, uHug.y + uHug.w) * 0.5;
  vec2 hugHalf = max(vec2(uHug.z - uHug.x, uHug.y - uHug.w) * 0.5, vec2(0.0001));
  float hugK = min(uHugFlow.z, min(hugHalf.x, hugHalf.y));
  float hugPer = 4.0 * (hugHalf.x - hugK) + 4.0 * (hugHalf.y - hugK) + 6.2832 * hugK;
  float hugTop = ((hugHalf.y - hugK) + 1.5708 * hugK + (hugHalf.x - hugK)) / hugPer;
  float hugTurn = fract(aSeed.y * 3.7 + aSeed.z);
  float hugGo = clamp(uHugOn.x * 1.6 - hugTurn * 0.6, 0.0, 1.0);
  float hugSide = mix(-1.0, 1.0, step(0.0, aPos.x));
  float hugFrom = clamp(abs(aPos.x) / (hugPer * 0.5), 0.0, 1.0);
  float hugTo = fract(abs(aSeed.x - 0.5) * 2.0 + uHugFlow.y * 0.016);
  float hugFar = mix(hugFrom, hugTo, smoothstep(0.25, 1.0, hugGo));
  float hugW = hugGrain * smoothstep(0.0, 0.3, hugGo);
  float hugSoft = step(aSeed.z, 0.4);
  vec2 hugJit = vec2(sin(aSeed.y * 91.7), cos(aSeed.y * 57.3)) * fract(aSeed.z * 7.31);
  vec2 hugP = roundRect(hugTop + hugSide * hugFar * 0.5, uHug, uHugFlow.z);
  vec2 hugQ = (hugP - hugMid) / hugHalf;
  float hugUpright = step(abs(hugQ.y), abs(hugQ.x));
  vec2 hugIn = -mix(vec2(0.0, sign(hugQ.y)), vec2(sign(hugQ.x), 0.0), hugUpright);
  hugIn *= mix(1.0, 0.0, (1.0 - hugUpright) * step(0.0, hugQ.y));
  float hugDeep = fract(aSeed.z * 23.7);
  hugDeep *= hugDeep;
  hugP += (hugJit * mix(1.4, mix(3.5, 7.0, uHugFlow.x), hugSoft) + drift.xy * 1.2 * uHugFlow.x
    + hugIn * hugSoft * hugDeep * mix(16.0, 24.0, uHugFlow.x)) * uPx;
  float scanW = uHugOn.y * step(0.84, aSeed.z);
  float scanWake = step(aSeed.y, 0.45) * fract(aSeed.y * 13.7);
  vec2 scanP = vec2(mix(uHug.x, uHug.z, fract(aSeed.x * 3.0 + aSeed.y)), uHugOn.z)
    + vec2(0.0, (hugJit.y * 1.2 + scanWake * 30.0) * uPx);
  hugP = mix(hugP, scanP, scanW);
  screen = mix(screen, hugP, hugW);

  vec2 away = screen - uPointer.xy;
  float near = exp(-dot(away, away) * 14.0) * uPointer.z * (1.0 - isLimb);
  screen += normalize(away + 0.0001) * near * 0.09;

  gl_Position = vec4(uCenter + screen * uScale, 0.0, 1.0);

  vec3 toCamera = normalize(vec3(-p.xy, CAMERA - p.z));
  float facing = dot(n, toCamera);
  float rim = pow(1.0 - clamp(abs(facing), 0.0, 1.0), 2.4);
  float key = max(dot(n, normalize(vec3(-0.5, 0.8, 0.55))), 0.0);
  float bounce = max(dot(n, normalize(vec3(0.0, -0.85, 0.5))), 0.0);
  float light = 0.07 + 0.45 * key * key + 1.1 * rim + 0.7 * pow(bounce, 3.0);
  light *= 1.0 - 0.3 * max(max(uGrid, uRows), max(uBars, max(uThink, max(uVoice, uEyes))));
  light += glow + near * 0.45;
  light = mix(light, 0.8 * open * core, isEye);
  light *= mix(1.0, 0.3 + 0.14 * sin(uTime * 1.2), uSleep);
  light *= fade;
  light *= mix(0.1, 1.0, smoothstep(-0.2, 0.15, facing));
  float hemY = mix(aPos.y, mix(tubeP.y, hand.y, isHand), isLimb);
  float hem = smoothstep(-1.0, -0.3, hemY);
  hem = mix(hem, smoothstep(-0.92, -0.62, hemY), uRows);
  float heldDepth = (HUG_CUT - p.y) / HUG_SINK;
  float heldOval = length(vec2(p.x / (BUST_HALF + FILLET_X), max(heldDepth, 0.0)));
  float heldHem = mix(mix(0.6, 1.0, smoothstep(HUG_CUT, HUG_CUT + 0.3, hemY)),
    0.6 * (1.0 - smoothstep(0.15, 1.0, heldOval)), step(0.0, heldDepth));
  hem = mix(hem, max(hem * step(heldDepth, 0.0), heldHem), uHugOn.x * surface);
  float reaching = smoothstep(0.0, 0.25, armA.z);
  light *= mix(hem, mix(hem, 1.0, armA.z) * reaching, isLimb);
  light *= 0.85 + 0.15 * sin(uTime * 1.3 + aSeed.x * 40.0);
  light = mix(light, trail, isRing);
  light *= mix(uDensity, 1.0, isHand);
  float lineLight = mix(0.85, 0.16, glowGrain);
  float ringLight = 0.42 + 0.2 * sin(uTime * 2.2 + along * 18.0);
  float handLight = mix(light * 0.22, mix(lineLight, ringLight, ringW), max(lineW, ringW));
  handLight = mix(handLight, (1.0 - age) * 0.75, dusty);
  light = mix(light, handLight, isHand);

  float hugDense = clamp(hugPer / uPx / 2400.0, 0.3, 1.8) * uHugGain;
  float hugLight = (0.3 + 0.18 * uHugFlow.x * sin(hugFar * 16.0 - uHugFlow.y * 2.2)) * mix(1.0, 0.3 * (1.0 - hugDeep), hugSoft) * hugDense;
  hugLight *= mix(1.0, smoothstep(0.0, 0.05, hugTo) * smoothstep(1.0, 0.95, hugTo), uHugFlow.x);
  hugLight = mix(0.5, hugLight, smoothstep(0.5, 1.0, hugGo));
  hugLight = mix(hugLight, mix(0.5, 0.16 * (1.0 - scanWake), step(0.001, scanWake)), scanW);
  float hugUnder = (1.0 - hugUpright) * step(0.0, hugQ.y)
    * smoothstep(BUST_HALF + FILLET_X + 0.1, BUST_HALF - 0.1, abs(hugP.x)) * (1.0 - scanW);
  hugLight *= 1.0 - 0.85 * hugUnder;
  light = mix(light, hugLight, hugW);

  float inside = step(uOcc.x, screen.x) * step(screen.x, uOcc.z) * step(uOcc.w, screen.y) * step(screen.y, uOcc.y);
  vec4 core4 = uOcc + vec4(uOccOn.y, -uOccOn.y, -uOccOn.y, uOccOn.y);
  float deep = step(core4.x, screen.x) * step(screen.x, core4.z) * step(core4.w, screen.y) * step(screen.y, core4.y);
  light *= 1.0 - mix(inside * uOccOn.x * (1.0 - hugW), deep * armC.z, isLimb);

  vColor = mix(vec3(1.0), vec3(1.0, 0.72, 0.44), armC.y * isHand);

  float bodySize = max(1.0, uSize * (0.8 + 0.7 * light) * persp * (0.75 + 0.5 * aSeed.y) * (1.0 + isRing * (1.0 + 3.0 * isDisc)));
  float fxSize = uDpr * (1.0 + 0.8 * aSeed.y);
  gl_PointSize = mix(bodySize, max(bodySize, fxSize), isHand * max(max(lineW, ringW), dusty));
  gl_PointSize = mix(gl_PointSize, fxSize, hugW);
  vAlpha = clamp(light, 0.0, 1.0);
}
`,ao=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,rt={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},ct={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},lt={yaw:0,pitch:0,roll:0,follow:1};function ut(t,i,c){const f=t.createShader(i);return f?(t.shaderSource(f,c),t.compileShader(f),t.getShaderParameter(f,t.COMPILE_STATUS)?f:null):null}const he=(t,i,c)=>Math.min(c,Math.max(i,t));function io(t,{reduced:i,pointer:c,level:f,rig:m,mouth:b,density:w}){const e=t.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!e)return null;const v=ut(e,e.VERTEX_SHADER,no),k=ut(e,e.FRAGMENT_SHADER,ao),l=e.createProgram();if(!v||!k||!l||(e.attachShader(l,v),e.attachShader(l,k),e.linkProgram(l),!e.getProgramParameter(l,e.LINK_STATUS)))return null;e.useProgram(l);const h=w??(window.innerWidth<640?3e4:7e4),u=2400,F=18e3,S=3600,P=5e3,U=2*(S+P),g=h+u+F+U,O=h+u+F,j=Zt(h),T=eo(u),E={pos:new Float32Array(g*3),nor:new Float32Array(g*3)};E.pos.set(j.pos),E.pos.set(T.pos,h*3),E.nor.set(j.nor),E.nor.set(T.nor,h*3);for(let a=h+u;a<O;a++)E.pos[a*3+1]=be+.86,E.nor[a*3+1]=1;const M=new Float32Array(g);M.fill(1,h,h+u),M.fill(2,h+u,O);const G=new Float32Array(g*3);for(let a=0;a<2;a++){const x=O+a*(S+P);for(let R=0;R<S+P;R++){const A=x+R,D=R>=S;M[A]=D?4:3,G[A*3]=D?(R-S+Math.random())/P:Math.random(),G[A*3+1]=Math.random(),G[A*3+2]=a;const H=Math.random()*Math.PI*2;E.nor[A*3]=Math.cos(H),E.nor[A*3+1]=Math.sin(H)}}const I=new Float32Array(g*3),ee=new Float32Array(g*3),te=new Float32Array(g*3),oe=new Float32Array(g),X=new Float32Array(g*3);for(let a=0;a<g;a++){oe[a]=14+Math.random()*26;for(let x=0;x<3;x++)X[a*3+x]=Math.random()}if(ee.set(E.nor),i)I.set(E.pos);else for(let a=0;a<g*3;a++)I[a]=(Math.random()-.5)*6;const ne=(a,x,R,A=3)=>{const D=e.createBuffer(),H=e.getAttribLocation(l,a);return e.bindBuffer(e.ARRAY_BUFFER,D),e.bufferData(e.ARRAY_BUFFER,x,R),e.enableVertexAttribArray(H),e.vertexAttribPointer(H,A,e.FLOAT,!1,0,0),D},Oe=ne("aPos",I,e.DYNAMIC_DRAW);ne("aNor",ee,e.STATIC_DRAW),ne("aSeed",X,e.STATIC_DRAW),ne("aKind",M,e.STATIC_DRAW,1),ne("aArm",G,e.STATIC_DRAW);const y=a=>e.getUniformLocation(l,a),J=y("uCenter"),W=y("uScale"),$=y("uSize"),Se=y("uTime"),De=y("uBody"),Ue=y("uHead"),Ie=y("uRoll"),Be=y("uPointer"),qe=y("uRipple"),We=y("uLevel"),Ye=y("uMouth"),o=y("uHaloStyle"),r=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(y),d=y("uOcc"),s=y("uOccOn"),_=y("uHug"),C=y("uHugOn"),L=y("uHugFlow");let z=0;const ce=y("uHugGain"),ke=y("uPx"),Ae=y("uDpr"),fe=y("uDensity"),ae=Object.keys(rt),me=ae.map(a=>y(rt[a])),ie=ae.map(()=>0);e.disable(e.DEPTH_TEST),e.enable(e.BLEND),e.blendFunc(e.ONE,e.ONE_MINUS_SRC_ALPHA),e.clearColor(0,0,0,0);let le="idle",K={width:0,height:0,cx:0,cy:0,unit:100},pe=1,Te=0,Ee=0,Re=0,He=0,ue=1,Pe=0,Me=0,Ge=0,Ke=0,Xe=0,Ve=100,Ze=0,Ce=0;const zt=a=>{const x=Math.exp(-a*7),R=E.pos;for(let V=0;V<g;V++){const je=oe[V]*a;for(let Q=V*3,Ft=Q+3;Q<Ft;Q++){const at=(te[Q]+(R[Q]-I[Q])*je)*x;te[Q]=at,I[Q]+=at*a}}const A=Math.min(1,a*2.6);ae.forEach((V,je)=>{ie[je]+=((le===V?1:0)-ie[je])*A});const D=ct[le]??lt;Ee+=(D.yaw-Ee)*A,Re+=(D.pitch-Re)*A,He+=(D.roll-He)*A,ue+=(D.follow-ue)*A;const H=le==="voice"?he(f.current,0,1):0;Ce+=(H-Ce)*Math.min(1,a*(H>Ce?20:6));const{x:B,y:Y,on:q}=c.current,se=t.getBoundingClientRect(),N=(B-se.left-K.cx)/K.unit,ze=-(Y-se.top-K.cy)/K.unit;if(Xe+=((q?1:0)-Xe)*Math.min(1,a*5),q){const V=Math.min(1,a*12);Ge+=(N-Ge)*V,Ke+=(ze-Ke)*V}const nt=Math.min(1,a*3);Pe+=((q?he(N/3.5,-1,1):0)-Pe)*nt,Me+=((q?he(-ze/3,-1,1):0)-Me)*nt,Ve+=a},jt=()=>{const a=m==null?void 0:m.current;a&&(K.cx=a.x,K.cy=a.y,K.unit=Math.max(1,a.u));const{width:x,height:R,cx:A,cy:D,unit:H}=K;e.uniform2f(J,A/x*2-1,1-D/R*2),e.uniform2f(W,H*2/x,H*2/R),e.uniform1f($,Math.max(1,H*.0052)*pe),e.uniform1f(ke,1/H),e.uniform1f(Ae,pe),e.uniform1f(fe,he((H/150)**.9,.16,1));const B=q=>(q-A)/H,Y=q=>-(q-D)/H;if(!a){for(const q of r)e.uniform4f(q,0,0,0,0);e.uniform2f(s,0,0),e.uniform3f(C,0,0,0),e.uniform3f(L,0,0,14/H);return}["r","l"].forEach((q,se)=>{const N=ze=>a[q+ze]??0;e.uniform4f(r[se],B(N("Hx")),Y(N("Hy")),N("Reach"),N("Bend")),e.uniform4f(r[2+se],B(N("Ex")),Y(N("Ey")),N("Line"),N("Ring")),e.uniform4f(r[4+se],N("Dust"),N("Warm"),N("Occlude"),0),e.uniform4f(r[6+se],B(N("RectL")),Y(N("RectT")),B(N("RectR")),Y(N("RectB")))}),e.uniform4f(d,B(a.occL),Y(a.occT),B(a.occR),Y(a.occB)),e.uniform2f(s,a.occOn,a.occInset/H),e.uniform4f(_,B(a.hugL),Y(a.hugT),B(a.hugR),Y(a.hugB)),e.uniform3f(C,a.hug,a.hugScan,Y(a.hugScanY)),e.uniform3f(L,a.hugFlow??0,z,(a.hugRad??14)/H),e.uniform1f(ce,oo)},ge=()=>{if(!K.width)return;e.clear(e.COLOR_BUFFER_BIT),jt(),e.uniform1f(Se,Te);const a=m==null?void 0:m.current;e.uniform2f(Ue,Ee+Pe*.5*ue+((a==null?void 0:a.yaw)??0),Re+Me*.24*ue+((a==null?void 0:a.pitch)??0)),e.uniform2f(De,Pe*.12*ue+Math.sin(Te*.4)*.05,Me*.05*ue+Math.sin(Te*.31)*.02),e.uniform1f(Ie,He+((a==null?void 0:a.roll)??0)),e.uniform1f(We,Ce);const x=b==null?void 0:b.current;e.uniform2f(Ye,x?he(x.open,0,1):-1,x?x.wide:1),e.uniform3f(Be,Ge,Ke,Xe),e.uniform2f(qe,Ve,Ze),me.forEach((R,A)=>e.uniform1f(R,ie[A])),e.bindBuffer(e.ARRAY_BUFFER,Oe),e.bufferSubData(e.ARRAY_BUFFER,0,I),e.drawArrays(e.POINTS,0,g)};let ye=0,Je=0;const et=a=>{var R;const x=Math.min(.033,(a-Je)/1e3);Je=a,Te+=x,z+=x*he(((R=m==null?void 0:m.current)==null?void 0:R.hugFlow)??0,0,1),zt(x),ge(),ye=requestAnimationFrame(et)},Lt=()=>{ye||i||(Je=performance.now(),ye=requestAnimationFrame(et))},tt=()=>{cancelAnimationFrame(ye),ye=0},ot=new IntersectionObserver(([a])=>a.isIntersecting?Lt():tt());return ot.observe(t),{setState(a){if(le=a,!i)return;ae.forEach((R,A)=>ie[A]=a===R?1:0);const x=ct[a]??lt;Ee=x.yaw,Re=x.pitch,He=x.roll,ge()},setHaloStyle(a){e.uniform1f(o,a),i&&ge()},ripple(a){i||(Ve=0,Ze=a)},refresh(){ge()},pulse(){if(i)return;const a=E.nor;for(let x=0;x<g;x++){const R=.5+Math.random()*1.1;for(let A=x*3,D=A+3;A<D;A++)te[A]+=a[A]*R}},setFrame(a,x,R,A,D){pe=Math.min(window.devicePixelRatio||1,2);const H=Math.max(1,Math.round(a*pe)),B=Math.max(1,Math.round(x*pe));(t.width!==H||t.height!==B)&&(t.width=H,t.height=B,e.viewport(0,0,H,B)),K={width:a,height:x,cx:R,cy:A,unit:D},i&&ge()},destroy(){tt(),ot.disconnect()}}}const Ct="(prefers-reduced-motion: reduce)";function so(t){const i=window.matchMedia(Ct);return i.addEventListener("change",t),()=>i.removeEventListener("change",t)}function ro(){return p.useSyncExternalStore(so,()=>window.matchMedia(Ct).matches,()=>!1)}const co=2.25;function lo({state:t="idle",level:i,followCursor:c=!0,className:f,density:m}){const b=p.useRef(null),w=p.useRef(null),e=p.useRef(null),v=p.useRef({x:0,y:0,on:!1}),k=p.useRef(0),l=ro();p.useEffect(()=>{const u=b.current,F=w.current;if(!u||!F)return;const S=io(u,{reduced:l,pointer:v,level:k,density:m});if(!S)return;e.current=S,S.setState(t);const P=()=>{const g=u.getBoundingClientRect(),O=F.getBoundingClientRect();!g.width||!g.height||S.setFrame(g.width,g.height,O.left-g.left+O.width/2,O.top-g.top+O.height/2,O.height/co)},U=new ResizeObserver(P);return U.observe(u),U.observe(F),P(),()=>{U.disconnect(),S.destroy(),e.current=null}},[l,m]),p.useEffect(()=>{var u;(u=e.current)==null||u.setState(t)},[t,l]),p.useEffect(()=>{if(t!=="voice"){k.current=0;return}if(i!==void 0){k.current=i;return}let u=0;const F=performance.now(),S=P=>{const U=(P-F)/1e3,g=Math.max(0,Math.sin(U*1.3))**.4,O=.5+.5*Math.sin(U*17+Math.sin(U*5.3)*2);k.current=.12+.55*g*O,u=requestAnimationFrame(S)};return u=requestAnimationFrame(S),()=>cancelAnimationFrame(u)},[t,i]);const h=c&&t==="idle";return p.useEffect(()=>{h||(v.current={...v.current,on:!1})},[h]),n.jsx("div",{className:`overflow-hidden bg-black ${f??"relative h-[560px] w-full"}`,onPointerMove:u=>{u.pointerType!=="touch"&&(v.current={x:u.clientX,y:u.clientY,on:h})},onPointerLeave:()=>{v.current={...v.current,on:!1}},children:n.jsxs("div",{className:"relative h-full w-full",children:[n.jsx("canvas",{ref:b,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),n.jsx("div",{className:"absolute inset-0 grid place-items-center",children:n.jsx("div",{ref:w,className:"h-[80%] w-full"})})]})})}const ht="ws-agent-thread",Ne=()=>{var t;return((t=document.querySelector('meta[name="csrf-token"]'))==null?void 0:t.content)??""},ve=()=>Math.random().toString(36).slice(2,10),_e=typeof window<"u"?window.SpeechRecognition||window.webkitSpeechRecognition:void 0,dt="ws-jarvis-voice",ft=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform),mt=typeof navigator<"u"&&(/iPhone|iPad|iPod/.test(navigator.userAgent)||navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);var vt;const pt=typeof window<"u"&&typeof window.MediaRecorder<"u"&&!!((vt=navigator.mediaDevices)!=null&&vt.getUserMedia),uo="Microphone access is off for this site. To turn it on: tap aA in the address bar → Website Settings → Microphone → Allow. Or open Settings → Apps → Safari → Microphone and choose Allow. Then tap the mic again; no reload needed.",ho="Microphone access is blocked for this site. Click the lock or site icon in the address bar, allow the microphone, then tap the mic again.",gt="I couldn't find a microphone on this device.",fo={off:"",asking:"Waiting for the microphone",listening:"Listening",transcribing:"Transcribing",blocked:"Microphone blocked"};async function yt(t,i){const c=await fetch(t,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Ne(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(i)}),f=await c.json().catch(()=>({}));if(c.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!c.ok&&!f.reply)throw new Error(f.message||"Something went wrong. Try again.");return f}const mo={idle:"Ready",listening:"Listening",voice:"Listening…",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function po({config:t}){const[i,c]=p.useState(!1),[f,m]=p.useState(!1),[b,w]=p.useState(""),[e,v]=p.useState(!1),[k,l]=p.useState("idle"),[h,u]=p.useState(()=>{try{return JSON.parse(sessionStorage.getItem(ht)||"[]")}catch{return[]}}),F=p.useRef(null),S=p.useRef(null),P=p.useRef(null),U=Nt(),[g,O]=p.useState(()=>{try{return localStorage.getItem(dt)==="1"}catch{return!1}}),[j,T]=p.useState("off"),E=j==="listening"||j==="asking",M=p.useRef(null),G=p.useRef(null),I=!!t.transcribeUrl&&pt&&(mt||!_e),ee=I||!!_e,te=p.useRef(null),oe=p.useRef(!1),X=p.useCallback(()=>{var o,r;(o=te.current)==null||o.pause(),te.current=null;try{(r=window.speechSynthesis)==null||r.cancel()}catch{}},[]),ne=p.useCallback(async o=>{const r=o.replace(/\s+/g," ").trim().slice(0,900);if(!r)return;X();const d=()=>l(s=>s==="speaking"?"idle":s);l("speaking");try{if(t.speakUrl&&t.voice){const C=await fetch(t.speakUrl,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":Ne(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({text:r})});if(C.status===200){const L=URL.createObjectURL(await C.blob()),z=new Audio(L);te.current=z,z.onended=()=>{URL.revokeObjectURL(L),d()},z.onerror=d,await z.play();return}}if(!window.speechSynthesis){d();return}const s=new SpeechSynthesisUtterance(r);s.rate=1.04;const _=window.speechSynthesis.getVoices().find(C=>/en[-_]US/i.test(C.lang)&&/Samantha|Google US|Aria|Jenny|Natural/i.test(C.name));_&&(s.voice=_),s.onend=d,s.onerror=d,window.speechSynthesis.speak(s)}catch{d()}},[t.speakUrl,t.voice,X]),Oe=()=>O(o=>{const r=!o;try{localStorage.setItem(dt,r?"1":"0")}catch{}return r||(X(),l("idle")),r});p.useEffect(()=>{try{sessionStorage.setItem(ht,JSON.stringify(h.slice(-30)))}catch{}},[h]),p.useEffect(()=>{var o;(o=F.current)==null||o.scrollTo({top:F.current.scrollHeight,behavior:U?"auto":"smooth"})},[h,e,U]),p.useEffect(()=>{const o=d=>{(d.metaKey||d.ctrlKey)&&!d.shiftKey&&d.key.toLowerCase()==="j"?(d.preventDefault(),c(s=>!s)):d.key==="Escape"&&i&&c(!1)};window.addEventListener("keydown",o);const r=()=>c(!0);return window.addEventListener("ws-agent-open",r),()=>{window.removeEventListener("keydown",o),window.removeEventListener("ws-agent-open",r)}},[i]),p.useEffect(()=>{i?(m(!0),requestAnimationFrame(()=>{var o;return(o=S.current)==null?void 0:o.focus()})):(X(),$(!0))},[i,X]);const y=(o,r)=>{P.current&&clearTimeout(P.current),l(o),P.current=setTimeout(()=>l("idle"),r)},J=async(o,r="ask")=>{if(e)return;const d=o.trim();if(!(r==="ask"&&!d)){u(s=>[...s,{id:ve(),from:"me",text:r==="brief"?"What needs my attention?":d}]),w(""),v(!0),P.current&&clearTimeout(P.current),l(r==="brief"||/attention|brief|focus|today|priorit/i.test(d)?"analyse":/email|draft|write/i.test(d)?"review":"thinking");try{const s=r==="brief"?await yt(t.briefUrl,{}):await yt(t.askUrl,{message:d}),_={id:ve(),from:"agent",text:String(s.reply||"")},C=s.type==="brief"?{..._,type:"brief",sections:s.sections||[]}:s.type==="draft"?{..._,type:"draft",draft:s.draft}:s.type==="task"?{..._,type:"task",task:s.task}:{..._,type:s.type==="error"?"error":"answer"};u(L=>[...L,C]),(g||oe.current)&&s.type!=="error"&&C.text?ne(C.text):y(s.type==="error"?"error":"speaking",s.type==="error"?2600:2400),oe.current=!1}catch(s){u(_=>[..._,{id:ve(),from:"agent",type:"error",text:s instanceof Error?s.message:"Something went wrong."}]),y("error",2600)}finally{v(!1)}}},W=(o,r="error")=>u(d=>[...d,{id:ve(),from:"agent",type:r,text:o}]),$=(o=!1)=>{var d;const r=G.current;if(r){if(r.timers.forEach(s=>clearTimeout(s)),o&&(r.rec.ondataavailable=null),r.rec.state!=="inactive")try{r.rec.stop()}catch{}r.stream.getTracks().forEach(s=>s.stop()),(d=r.ctx)==null||d.close().catch(()=>{}),G.current=null,o&&(T("off"),l("idle"))}if(M.current){const s=M.current;M.current=null;try{o?s.abort():s.stop()}catch{}o&&(T("off"),l("idle"))}},Se=()=>{$(!0),T("blocked"),W(mt?uo:ho),y("error",2600),setTimeout(()=>T(o=>o==="blocked"?"off":o),6e3)},De=async o=>{if(!o.size){T("off"),l("idle");return}T("transcribing"),l("thinking");try{const r=new FormData,d=o.type.includes("webm")?"webm":o.type.includes("ogg")?"ogg":"m4a";r.append("audio",o,"jarvis."+d),r.append("language",(navigator.language||"en").slice(0,2));const s=await fetch(t.transcribeUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","X-CSRF-TOKEN":Ne(),"X-Requested-With":"XMLHttpRequest"},body:r}),_=await s.json().catch(()=>({}));if(T("off"),!s.ok){W(_.message||"I couldn't make out the recording. Try again, or type it."),y("error",2600);return}const C=String(_.text||"").trim();if(!C){W("I didn't catch anything. Tap the mic and try again, a little closer.","answer"),l("idle");return}oe.current=!0,J(C)}catch{T("off"),W("I couldn't reach the server to transcribe that. Check the connection and try again."),y("error",2600)}},Ue=async()=>{T("asking"),l("voice");let o;try{o=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:!0,noiseSuppression:!0}})}catch(L){const z=L==null?void 0:L.name;z==="NotAllowedError"||z==="SecurityError"?Se():(T("off"),W(z==="NotFoundError"?gt:"The microphone didn't start. Close other apps using it and try again."),y("error",2600));return}const r=["audio/mp4","audio/webm;codecs=opus","audio/webm","audio/ogg"].find(L=>{var z;return(z=MediaRecorder.isTypeSupported)==null?void 0:z.call(MediaRecorder,L)});let d;try{d=r?new MediaRecorder(o,{mimeType:r}):new MediaRecorder(o)}catch{o.getTracks().forEach(L=>L.stop()),T("off"),W("This browser can't record audio. Type your message instead."),y("error",2600);return}const s=[];d.ondataavailable=L=>{var z;(z=L.data)!=null&&z.size&&s.push(L.data)},d.onstop=()=>{d.ondataavailable&&De(new Blob(s,{type:d.mimeType||r||"audio/mp4"}))};const _=[window.setTimeout(()=>$(),3e4)],C={rec:d,stream:o,timers:_};G.current=C;try{const L=window.AudioContext||window.webkitAudioContext,z=new L;C.ctx=z;const ce=z.createAnalyser();ce.fftSize=1024,z.createMediaStreamSource(o).connect(ce);const ke=new Uint8Array(ce.fftSize);let Ae=!1,fe=0;const ae=()=>{if(G.current!==C)return;ce.getByteTimeDomainData(ke);let me=0;for(const le of ke)me=Math.max(me,Math.abs(le-128));const ie=performance.now();if(me>18)Ae=!0,fe=ie;else if(Ae&&ie-fe>1600){$();return}_.push(window.setTimeout(ae,120))};fe=performance.now(),ae()}catch{}d.start(),T("listening")},Ie=()=>{if(j==="transcribing"||j==="asking")return;if(E){$();return}if(X(),I){Ue();return}if(!_e)return;const o=new _e;o.lang=navigator.language||"en-US",o.interimResults=!0,o.continuous=!1;let r="",d=!1;o.onresult=s=>{r=Array.from(s.results).map(_=>{var C;return((C=_[0])==null?void 0:C.transcript)??""}).join(" ").trim(),w(r)},o.onerror=s=>{if(d=!0,M.current=null,s.error==="not-allowed"||s.error==="service-not-allowed"){Se();return}T("off"),l("idle"),s.error==="audio-capture"?W(gt):s.error==="network"&&W("Speech recognition needs a connection. Try again, or type it.")},o.onend=()=>{M.current=null,!d&&(T("off"),r?(oe.current=!0,J(r)):l("idle"))},M.current=o,T("listening"),l("voice"),window.setTimeout(()=>{M.current===o&&!r&&(d=!0,$(!0),W(t.transcribeUrl&&pt?"I didn't hear anything. Tap the mic and try again.":"Voice input isn't responding in this browser. Type your message instead.","answer"))},12e3);try{o.start()}catch{M.current=null,T("off"),l("idle")}},Be=o=>{w(o),!e&&(P.current&&clearTimeout(P.current),l(o.trim()?"listening":"idle"))},qe=async o=>{try{if(!(await fetch(t.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":Ne(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:o.task.title,due:o.task.due,organization_id:o.task.organization_id})})).ok)throw new Error;u(d=>d.map(s=>s.id===o.id?{...s,done:"added"}:s)),y("speaking",1200)}catch{u(r=>[...r,{id:ve(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),y("error",2600)}},We=o=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(o.lead_url,location.origin).pathname,to:o.to,subject:o.subject,body:o.body}))}catch{}location.assign(o.lead_url+"#agent-draft")},Ye=[{label:"What needs my attention?",act:()=>J("","brief")},{label:"Draft a follow-up email…",act:()=>{var o;w("Draft a follow-up email to "),(o=S.current)==null||o.focus()}},{label:"Remind me to…",act:()=>{var o;w("Remind me tomorrow to "),(o=S.current)==null||o.focus()}}];return n.jsxs(n.Fragment,{children:[n.jsx(Ot,{children:!i&&n.jsxs(it.button,{type:"button",className:"ws-agent-fab",onClick:()=>c(!0),"aria-label":`Open Jarvis (${ft?"⌘":"Ctrl"}+J)`,title:`Jarvis · ${ft?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[n.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),n.jsx(Ut,{size:18,strokeWidth:1.8,"aria-hidden":"true"})]},"agent-fab")}),f&&n.jsxs(it.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Jarvis","aria-hidden":!i,initial:!1,animate:i?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:i?"visible":"hidden"},children:[n.jsxs("div",{className:"ws-agent-stage",children:[i&&n.jsx(lo,{state:k,density:16e3,className:"absolute inset-0"}),n.jsxs("header",{className:"ws-agent-head",children:[n.jsxs("div",{children:[n.jsx("b",{children:"Jarvis"}),n.jsxs("span",{"aria-live":"polite",children:[n.jsx("i",{className:"ws-agent-dot is-"+(j==="blocked"?"error":k)}),fo[j]||(mo[k]??"Working")]})]}),n.jsxs("div",{className:"ws-agent-headbtns",children:[n.jsx("button",{type:"button",onClick:Oe,"aria-pressed":g,"aria-label":g?"Stop reading replies aloud":"Read replies aloud",title:g?"Voice on":"Voice off",children:g?n.jsx(Vt,{size:16}):n.jsx(Jt,{size:16})}),n.jsx("button",{type:"button",onClick:()=>c(!1),"aria-label":"Close Jarvis",children:n.jsx(It,{size:16})})]})]})]}),n.jsxs("div",{className:"ws-agent-thread",ref:F,children:[!h.length&&n.jsxs("div",{className:"ws-agent-hello",children:[n.jsxs("p",{children:[n.jsxs("b",{children:["Hi ",t.userName.split(" ")[0],", I'm Jarvis."]})," I can tell you what needs attention across your leads, tasks, calls and deals, draft emails for you to review, and set up tasks."]}),!t.aiReady&&n.jsx("p",{className:"ws-agent-note",children:"The briefing works now. Email drafts and free questions need the AI model turned on in Settings → BlackSync AI."}),ee&&n.jsx("p",{className:"ws-agent-note",children:"Tap the mic to talk to me; turn on the speaker to hear replies."}),n.jsx("p",{className:"ws-agent-note",children:"I never send, delete or spend anything. You do that, in the CRM."})]}),h.map(o=>n.jsx("div",{className:"ws-agent-msg is-"+o.from+("type"in o?" is-"+o.type:""),children:o.from==="me"?n.jsx("p",{children:o.text}):n.jsx(go,{message:o,onDraft:r=>J(`Draft a follow-up email to ${r}`),onOpenDraft:We,onAddTask:qe,onSkipTask:r=>u(d=>d.map(s=>s.id===r?{...s,done:"skipped"}:s))})},o.id)),e&&n.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[n.jsx("span",{}),n.jsx("span",{}),n.jsx("span",{})]})]}),n.jsxs("div",{className:"ws-agent-chips",children:[Ye.map(o=>n.jsx("button",{type:"button",onClick:o.act,disabled:e,children:o.label},o.label)),!!h.length&&n.jsx("button",{type:"button",onClick:()=>{u([]),l("idle")},disabled:e,children:"Clear"})]}),n.jsxs("form",{className:"ws-agent-input",onSubmit:o=>{o.preventDefault(),J(b)},children:[n.jsx("textarea",{ref:S,rows:1,value:b,maxLength:2e3,placeholder:j==="listening"?"Listening… tap ■ when you're done":j==="transcribing"?"Turning that into text…":"Ask Jarvis, or tell me what to draft…","aria-label":"Message Jarvis",onChange:o=>Be(o.target.value),onBlur:()=>{!e&&k==="listening"&&l("idle")},onKeyDown:o=>{o.key==="Enter"&&!o.shiftKey&&(o.preventDefault(),J(b))}}),ee&&n.jsx("button",{type:"button",className:"ws-agent-mic"+(E?" is-on":"")+(j==="transcribing"?" is-busy":"")+(j==="blocked"?" is-blocked":""),onClick:Ie,disabled:e||j==="transcribing","aria-pressed":E,"aria-label":E?"Stop listening":j==="blocked"?"Microphone blocked: tap to try again":"Talk to Jarvis",children:E?n.jsx(Xt,{size:14}):j==="blocked"?n.jsx(Yt,{size:16}):n.jsx(Gt,{size:16})}),n.jsx("button",{type:"submit",disabled:e||!b.trim(),"aria-label":"Send to Jarvis",children:n.jsx(Dt,{size:16})})]})]})]})}function go({message:t,onDraft:i,onOpenDraft:c,onAddTask:f,onSkipTask:m}){const[b,w]=p.useState(t.type==="draft"?t.draft.subject:""),[e,v]=p.useState(t.type==="draft"?t.draft.body:""),[k,l]=p.useState(!1);if(t.type==="brief")return n.jsxs("div",{className:"ws-agent-brief",children:[n.jsx("p",{children:t.text}),t.sections.map(h=>n.jsxs("section",{children:[n.jsxs("h4",{children:[h.title," ",n.jsx("small",{children:h.items.length})]}),n.jsx("ul",{children:h.items.map((u,F)=>n.jsxs("li",{children:[n.jsxs("a",{href:u.url??"#",children:[n.jsx("b",{children:u.title}),n.jsx("small",{children:u.detail})]}),u.lead_id&&n.jsx("button",{type:"button",onClick:()=>i(u.title),title:"Draft a follow-up email",children:n.jsx(Bt,{size:13})}),n.jsx(st,{size:13,"aria-hidden":"true"})]},F))})]},h.key))]});if(t.type==="draft"){const h=t.draft;return n.jsxs("div",{className:"ws-agent-draft",children:[n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-mail",children:[n.jsxs("div",{children:[n.jsx("span",{children:"To"}),h.to?n.jsx("b",{children:h.to_name?`${h.to_name} <${h.to}>`:h.to}):n.jsxs("em",{children:["No email on file for ",h.lead]})]}),n.jsxs("label",{children:[n.jsx("span",{children:"Subject"}),n.jsx("input",{value:b,onChange:u=>w(u.target.value),maxLength:255})]}),n.jsx("textarea",{value:e,onChange:u=>v(u.target.value),rows:8,"aria-label":"Email body"})]}),n.jsxs("div",{className:"ws-agent-actions",children:[n.jsxs("button",{type:"button",className:"is-primary",onClick:()=>c({...h,subject:b,body:e}),children:["Review & send from lead",n.jsx(st,{size:14})]}),n.jsxs("button",{type:"button",onClick:()=>{var u;(u=navigator.clipboard)==null||u.writeText(`Subject: ${b}

${e}`),l(!0),setTimeout(()=>l(!1),1600)},children:[k?n.jsx(qt,{size:14}):n.jsx(Wt,{size:14}),k?"Copied":"Copy"]})]})]})}if(t.type==="task"){const h=t.task;return n.jsxs("div",{className:"ws-agent-task",children:[n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-taskcard",children:[n.jsx(Kt,{size:15}),n.jsxs("div",{children:[n.jsx("b",{children:h.title}),n.jsx("small",{children:[h.due?"Due "+new Date(h.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",h.lead].filter(Boolean).join(" · ")})]})]}),t.done?n.jsx("p",{className:"ws-agent-note",children:t.done==="added"?"Added to your tasks.":"Skipped."}):n.jsxs("div",{className:"ws-agent-actions",children:[n.jsx("button",{type:"button",className:"is-primary",onClick:()=>f(t),children:"Add task"}),n.jsx("button",{type:"button",onClick:()=>m(t.id),children:"Not now"})]})]})}return n.jsx("p",{children:t.text})}const xt=document.getElementById("ws-agent"),wt=document.getElementById("ws-agent-config");xt&&wt&&_t.createRoot(xt).render(n.jsx(po,{config:JSON.parse(wt.textContent||"{}")}));
